<?php
// my_reservations.php - Page complète des réservations utilisateur
require_once 'config/database.php';

SessionManager::requireLogin();

$db = new Database();
$conn = $db->getConnection();
$user = SessionManager::getUser();

$success = '';
$error = '';

// Traitement de la modification/annulation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cancel_reservation'])) {
        $reservation_id = intval($_POST['reservation_id']);
        
        $stmt = $conn->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ? AND user_id = ?");
        if ($stmt->execute([$reservation_id, $user['id']])) {
            $success = 'Réservation annulée avec succès!';
        } else {
            $error = 'Erreur lors de l\'annulation.';
        }
    }
}

// Filtres
$filter = $_GET['filter'] ?? 'all';
$search = $_GET['search'] ?? '';

// Construction de la requête avec filtres
$where_conditions = ["r.user_id = ?"];
$params = [$user['id']];

if ($filter === 'upcoming') {
    $where_conditions[] = "r.reservation_date >= CURDATE() AND r.status = 'confirmed'";
} elseif ($filter === 'past') {
    $where_conditions[] = "r.reservation_date < CURDATE()";
} elseif ($filter === 'today') {
    $where_conditions[] = "r.reservation_date = CURDATE()";
} elseif ($filter === 'cancelled') {
    $where_conditions[] = "r.status = 'cancelled'";
} else {
    $where_conditions[] = "r.status != 'cancelled'";
}

if (!empty($search)) {
    $where_conditions[] = "(r.title LIKE ? OR ro.name LIKE ? OR r.description LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$where_clause = implode(' AND ', $where_conditions);

try {
    // Récupérer toutes les réservations avec filtres
    $stmt = $conn->prepare("
        SELECT r.*, ro.name as room_name, ro.floor, ro.capacity
        FROM reservations r
        JOIN rooms ro ON r.room_id = ro.id
        WHERE $where_clause
        ORDER BY r.reservation_date DESC, r.start_time DESC
    ");
    $stmt->execute($params);
    $reservations = $stmt->fetchAll();

    // Statistiques
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_reservations,
            SUM(CASE WHEN reservation_date >= CURDATE() AND status = 'confirmed' THEN 1 ELSE 0 END) as upcoming,
            SUM(CASE WHEN reservation_date < CURDATE() THEN 1 ELSE 0 END) as past,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
        FROM reservations 
        WHERE user_id = ?
    ");
    $stmt->execute([$user['id']]);
    $stats = $stmt->fetch();

} catch (PDOException $e) {
    $error = 'Erreur lors du chargement des réservations.';
    $reservations = [];
    $stats = ['total_reservations' => 0, 'upcoming' => 0, 'past' => 0, 'cancelled' => 0];
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes Réservations - RoomReserve</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    .card-hover {
        transition: all 0.3s ease;
    }

    .card-hover:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
    }
    </style>
</head>

<body class="bg-gray-50 min-h-screen">
    <!-- Header -->
    <header class="bg-white shadow-sm border-b sticky top-0 z-50">
        <div class="container mx-auto px-4 py-4 flex justify-between items-center">
            <div class="flex items-center space-x-4">
                <a href="<?php echo $user['role'] === 'admin' ? 'admin_dashboard.php' : 'client_dashboard.php'; ?>"
                    class="flex items-center space-x-2 text-blue-600 hover:text-blue-800">
                    <i class="fas fa-arrow-left"></i>
                    <span>Retour au dashboard</span>
                </a>
                <span class="text-gray-500">|</span>
                <h1 class="text-xl font-bold text-gray-800">Mes Réservations</h1>
            </div>

            <div class="flex items-center space-x-4">
                <span class="text-gray-700"><?php echo $user['first_name'] . ' ' . $user['last_name']; ?></span>
                <a href="logout.php" class="text-red-500 hover:text-red-700">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </header>

    <!-- Messages -->
    <?php if ($success): ?>
    <div class="container mx-auto px-4 mt-4">
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg">
            <i class="fas fa-check-circle mr-2"></i><?php echo $success; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="container mx-auto px-4 mt-4">
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg">
            <i class="fas fa-exclamation-triangle mr-2"></i><?php echo $error; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Main Content -->
    <main class="container mx-auto px-4 py-8">
        <!-- Statistiques -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-blue-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Total</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['total_reservations']; ?></h3>
                    </div>
                    <i class="fas fa-calendar-alt text-blue-500 text-3xl"></i>
                </div>
            </div>
            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-green-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">À venir</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['upcoming']; ?></h3>
                    </div>
                    <i class="fas fa-calendar-plus text-green-500 text-3xl"></i>
                </div>
            </div>
            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-yellow-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Passées</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['past']; ?></h3>
                    </div>
                    <i class="fas fa-calendar-check text-yellow-500 text-3xl"></i>
                </div>
            </div>
            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-red-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Annulées</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['cancelled']; ?></h3>
                    </div>
                    <i class="fas fa-calendar-times text-red-500 text-3xl"></i>
                </div>
            </div>
        </div>

        <!-- Filtres et Recherche -->
        <div class="bg-white rounded-xl shadow-md p-6 mb-8">
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center space-y-4 md:space-y-0">
                <div class="flex flex-wrap gap-2">
                    <a href="?filter=all&search=<?php echo urlencode($search); ?>"
                        class="px-4 py-2 rounded-lg font-medium transition <?php echo $filter === 'all' ? 'bg-blue-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">
                        <i class="fas fa-list mr-2"></i>Toutes
                    </a>
                    <a href="?filter=upcoming&search=<?php echo urlencode($search); ?>"
                        class="px-4 py-2 rounded-lg font-medium transition <?php echo $filter === 'upcoming' ? 'bg-green-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">
                        <i class="fas fa-clock mr-2"></i>À venir
                    </a>
                    <a href="?filter=today&search=<?php echo urlencode($search); ?>"
                        class="px-4 py-2 rounded-lg font-medium transition <?php echo $filter === 'today' ? 'bg-yellow-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">
                        <i class="fas fa-calendar-day mr-2"></i>Aujourd'hui
                    </a>
                    <a href="?filter=past&search=<?php echo urlencode($search); ?>"
                        class="px-4 py-2 rounded-lg font-medium transition <?php echo $filter === 'past' ? 'bg-purple-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">
                        <i class="fas fa-history mr-2"></i>Passées
                    </a>
                    <a href="?filter=cancelled&search=<?php echo urlencode($search); ?>"
                        class="px-4 py-2 rounded-lg font-medium transition <?php echo $filter === 'cancelled' ? 'bg-red-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">
                        <i class="fas fa-ban mr-2"></i>Annulées
                    </a>
                </div>

                <form method="GET" class="flex">
                    <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                    <div class="relative">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"
                            placeholder="Rechercher une réservation..."
                            class="w-64 px-4 py-2 pl-10 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                    </div>
                    <button type="submit"
                        class="ml-2 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition">
                        <i class="fas fa-search"></i>
                    </button>
                </form>
            </div>
        </div>

        <!-- Liste des réservations -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <?php if (empty($reservations)): ?>
            <div class="text-center py-12">
                <i class="fas fa-calendar-times text-6xl text-gray-300 mb-4"></i>
                <h3 class="text-xl font-semibold text-gray-600 mb-2">Aucune réservation trouvée</h3>
                <p class="text-gray-500 mb-6">
                    <?php if (!empty($search)): ?>
                    Aucune réservation ne correspond à votre recherche.
                    <?php else: ?>
                    Vous n'avez pas encore de réservations.
                    <?php endif; ?>
                </p>
                <a href="<?php echo $user['role'] === 'admin' ? 'admin_dashboard.php' : 'client_dashboard.php'; ?>"
                    class="bg-blue-600 text-white px-6 py-3 rounded-lg hover:bg-blue-700 transition">
                    <i class="fas fa-plus mr-2"></i>Créer une réservation
                </a>
            </div>
            <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($reservations as $reservation): ?>
                <?php
                        $reservation_date = new DateTime($reservation['reservation_date']);
                        $today = new DateTime();
                        $is_today = $reservation_date->format('Y-m-d') === $today->format('Y-m-d');
                        $is_past = $reservation_date < $today && !$is_today;
                        $is_upcoming = $reservation_date > $today;
                        $can_cancel = $reservation['status'] === 'confirmed' && !$is_past;
                        ?>

                <div
                    class="border rounded-lg p-6 hover:shadow-md transition <?php echo $is_past ? 'opacity-75' : ''; ?>">
                    <div class="flex flex-col lg:flex-row lg:justify-between lg:items-center">
                        <div class="flex-1 mb-4 lg:mb-0">
                            <div class="flex items-center space-x-3 mb-2">
                                <h3 class="text-lg font-semibold text-gray-800">
                                    <?php echo htmlspecialchars($reservation['title']); ?>
                                </h3>
                                <span class="px-2 py-1 text-xs rounded-full font-medium
                                            <?php 
                                            echo match($reservation['status']) {
                                                'confirmed' => $is_today ? 'bg-blue-100 text-blue-800' : ($is_past ? 'bg-gray-100 text-gray-800' : 'bg-green-100 text-green-800'),
                                                'pending' => 'bg-yellow-100 text-yellow-800',
                                                'cancelled' => 'bg-red-100 text-red-800',
                                                default => 'bg-gray-100 text-gray-800'
                                            };
                                            ?>">
                                    <?php 
                                            if ($reservation['status'] === 'confirmed') {
                                                if ($is_today) echo 'Aujourd\'hui';
                                                elseif ($is_past) echo 'Terminée';
                                                else echo 'Confirmée';
                                            } else {
                                                echo ucfirst($reservation['status']);
                                            }
                                            ?>
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-600">
                                <div class="space-y-2">
                                    <div class="flex items-center">
                                        <i class="fas fa-door-open mr-2 text-blue-500"></i>
                                        <span><?php echo htmlspecialchars($reservation['room_name']); ?></span>
                                        <span class="ml-2 text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded">
                                            <?php echo htmlspecialchars($reservation['floor']); ?>
                                        </span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="fas fa-users mr-2 text-green-500"></i>
                                        <span>Capacité: <?php echo $reservation['capacity']; ?> personnes</span>
                                    </div>
                                </div>

                                <div class="space-y-2">
                                    <div class="flex items-center">
                                        <i class="fas fa-calendar mr-2 text-purple-500"></i>
                                        <span class="<?php echo $is_today ? 'font-medium text-blue-600' : ''; ?>">
                                            <?php echo $reservation_date->format('l d F Y'); ?>
                                        </span>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="fas fa-clock mr-2 text-orange-500"></i>
                                        <span>
                                            <?php echo formatTime($reservation['start_time']) . ' - ' . formatTime($reservation['end_time']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <?php if (!empty($reservation['description'])): ?>
                            <div class="mt-3 p-3 bg-gray-50 rounded-lg">
                                <p class="text-sm text-gray-700">
                                    <i class="fas fa-info-circle mr-2 text-blue-500"></i>
                                    <?php echo htmlspecialchars($reservation['description']); ?>
                                </p>
                            </div>
                            <?php endif; ?>

                            <?php if (!empty($reservation['participants'])): ?>
                            <div class="mt-3">
                                <p class="text-sm text-gray-600 mb-1">
                                    <i class="fas fa-users mr-2"></i>Participants:
                                </p>
                                <div class="flex flex-wrap gap-1">
                                    <?php 
                                                $participants = explode(',', $reservation['participants']);
                                                foreach ($participants as $participant): 
                                                    if (trim($participant)):
                                                ?>
                                    <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded">
                                        <?php echo htmlspecialchars(trim($participant)); ?>
                                    </span>
                                    <?php 
                                                    endif;
                                                endforeach; 
                                                ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="flex items-center space-x-3">
                            <?php if ($can_cancel): ?>
                            <form method="POST" class="inline"
                                onsubmit="return confirm('Êtes-vous sûr de vouloir annuler cette réservation ?')">
                                <input type="hidden" name="reservation_id" value="<?php echo $reservation['id']; ?>">
                                <button type="submit" name="cancel_reservation"
                                    class="px-4 py-2 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 transition text-sm font-medium">
                                    <i class="fas fa-times mr-1"></i>Annuler
                                </button>
                            </form>
                            <?php endif; ?>

                            <div class="text-xs text-gray-400">
                                Créée le <?php echo formatDateTime($reservation['created_at']); ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination (si nécessaire) -->
            <div class="mt-8 flex justify-center">
                <p class="text-sm text-gray-600">
                    Affichage de <?php echo count($reservations); ?> réservation(s)
                </p>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white py-8 mt-12">
        <div class="container mx-auto px-4 text-center">
            <div class="flex items-center justify-center space-x-2 mb-4">
                <i class="fas fa-calendar-alt text-2xl"></i>
                <h3 class="text-xl font-bold">RoomReserve</h3>
            </div>
            <p class="text-gray-400">&copy; 2024 RoomReserve. Tous droits réservés.</p>
        </div>
    </footer>

    <script>
    // Auto-actualisation toutes les 5 minutes pour les réservations du jour
    if (new URLSearchParams(window.location.search).get('filter') === 'today') {
        setTimeout(() => {
            window.location.reload();
        }, 300000); // 5 minutes
    }

    // Confirmation avant annulation avec détails
    document.querySelectorAll('form[method="POST"]').forEach(form => {
        form.addEventListener('submit', function(e) {
            if (this.querySelector('button[name="cancel_reservation"]')) {
                const title = this.closest('.border').querySelector('h3').textContent.trim();
                if (!confirm(`Êtes-vous sûr de vouloir annuler la réservation "${title}" ?`)) {
                    e.preventDefault();
                }
            }
        });
    });
    </script>
</body>

</html>