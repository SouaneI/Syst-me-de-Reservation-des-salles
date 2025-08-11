<?php
// client_dashboard.php - Dashboard pour les clients
require_once 'config/database.php';  // Contient déjà la classe Database
require_once 'config/utils.php';

SessionManager::requireLogin();

$db = new Database();
$conn = $db->getConnection();
$user = SessionManager::getUser();

// Vérifier que l'utilisateur est bien un client
if ($user['role'] !== 'client') {
    header('Location: admin_dashboard.php');
    exit();
}

$success = '';
$error = '';

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_reservation'])) {
        // Création d'une nouvelle réservation
        $room_id = intval($_POST['room_id']);
        $title = htmlspecialchars(trim($_POST['title']));
        $description = htmlspecialchars(trim($_POST['description']));
        $reservation_date = $_POST['reservation_date'];
        $start_time = $_POST['start_time'];
        $duration = intval($_POST['duration']);
        $participants = htmlspecialchars(trim($_POST['participants']));
        
        // Calculer l'heure de fin
        $end_time = date('H:i:s', strtotime($start_time . ' + ' . $duration . ' minutes'));
        
        // Vérifier les conflits
        $stmt = $conn->prepare("
            SELECT COUNT(*) as conflicts FROM reservations 
            WHERE room_id = ? AND reservation_date = ? 
            AND status IN ('confirmed', 'pending')
            AND ((start_time < ? AND end_time > ?) 
                OR (start_time < ? AND end_time > ?)
                OR (start_time >= ? AND end_time <= ?))
        ");
        $stmt->execute([
            $room_id, $reservation_date,
            $start_time, $start_time,
            $end_time, $end_time,
            $start_time, $end_time
        ]);
        
        if ($stmt->fetchColumn() > 0) {
            $error = 'Cette salle est déjà réservée pour ce créneau.';
        } else {
            // Créer la réservation
            $stmt = $conn->prepare("
                INSERT INTO reservations (user_id, room_id, title, description, reservation_date, start_time, end_time, participants, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'confirmed')
            ");
            
            if ($stmt->execute([$user['id'], $room_id, $title, $description, $reservation_date, $start_time, $end_time, $participants])) {
                $success = 'Réservation créée avec succès!';
            } else {
                $error = 'Erreur lors de la création de la réservation.';
            }
        }
    } elseif (isset($_POST['cancel_reservation'])) {
        // Annulation d'une réservation
        $reservation_id = intval($_POST['reservation_id']);
        
        $stmt = $conn->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ? AND user_id = ?");
        if ($stmt->execute([$reservation_id, $user['id']])) {
            $success = 'Réservation annulée avec succès!';
        } else {
            $error = 'Erreur lors de l\'annulation de la réservation.';
        }
    }
}

// Récupération des données pour le dashboard
try {
    // Statistiques utilisateur
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_reservations,
            SUM(CASE WHEN reservation_date = CURDATE() THEN 1 ELSE 0 END) as today_reservations,
            SUM(CASE WHEN reservation_date > CURDATE() AND status = 'confirmed' THEN 1 ELSE 0 END) as upcoming_reservations
        FROM reservations 
        WHERE user_id = ? AND status != 'cancelled'
    ");
    $stmt->execute([$user['id']]);
    $stats = $stmt->fetch();

    // Réservations récentes
    $stmt = $conn->prepare("
        SELECT r.*, ro.name as room_name, ro.floor
        FROM reservations r
        JOIN rooms ro ON r.room_id = ro.id
        WHERE r.user_id = ? AND r.status != 'cancelled'
        ORDER BY r.reservation_date DESC, r.start_time DESC
        LIMIT 5
    ");
    $stmt->execute([$user['id']]);
    $recent_reservations = $stmt->fetchAll();

    // Salles disponibles
    $stmt = $conn->prepare("SELECT * FROM rooms WHERE status = 'active' ORDER BY name");
    $stmt->execute();
    $rooms = $stmt->fetchAll();

    // Équipements
    $stmt = $conn->prepare("SELECT * FROM equipment ORDER BY name");
    $stmt->execute();
    $equipment = $stmt->fetchAll();

} catch (PDOException $e) {
    $error = 'Erreur lors du chargement des données.';
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Client - Reservation de Salle</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    .card-hover {
        transition: all 0.3s ease;
    }

    .card-hover:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
    }
    </style>
</head>

<body class="bg-gray-50">
    <!-- Header -->
    <header class="bg-white shadow-sm border-b">
        <div class="container mx-auto px-4 py-4 flex justify-between items-center">
            <div class="flex items-center space-x-4">
                <div class="flex items-center space-x-2">
                    <i class="fas fa-user-circle text-gray-600"></i>
                    <span class="text-gray-700"><?php echo $user['first_name'] . ' ' . $user['last_name']; ?></span>
                </div>
                <a href="logout.php" class="bg-red-500 text-white px-4 py-2 rounded-lg hover:bg-red-600 transition">
                    <i class="fas fa-sign-out-alt"></i> Déconnexion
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
        <!-- Welcome Section -->
        <div class="mb-8">
            <h2 class="text-3xl font-bold text-gray-800 mb-2">
                Bienvenue, <?php echo $user['first_name']; ?>!
            </h2>
            <p class="text-gray-600">Gérez vos réservations de salles facilement</p>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-blue-500 card-hover">
                <div class="flex justify-between">
                    <div>
                        <p class="text-gray-500">Total réservations</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['total_reservations'] ?? 0; ?>
                        </h3>
                    </div>
                    <i class="fas fa-calendar-check text-blue-500 text-3xl"></i>
                </div>
            </div>
            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-green-500 card-hover">
                <div class="flex justify-between">
                    <div>
                        <p class="text-gray-500">Aujourd'hui</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['today_reservations'] ?? 0; ?>
                        </h3>
                    </div>
                    <i class="fas fa-calendar-day text-green-500 text-3xl"></i>
                </div>
            </div>
            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-purple-500 card-hover">
                <div class="flex justify-between">
                    <div>
                        <p class="text-gray-500">À venir</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $stats['upcoming_reservations'] ?? 0; ?>
                        </h3>
                    </div>
                    <i class="fas fa-clock text-purple-500 text-3xl"></i>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- Nouvelle Réservation -->
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-xl font-semibold text-gray-800 mb-4">
                    <i class="fas fa-plus-circle mr-2 text-blue-600"></i>Nouvelle Réservation
                </h3>

                <form method="POST" class="space-y-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Salle</label>
                        <select name="room_id" required
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="">Sélectionnez une salle</option>
                            <?php foreach ($rooms as $room): ?>
                            <option value="<?php echo $room['id']; ?>">
                                <?php echo $room['name']; ?> - <?php echo $room['floor']; ?>
                                (<?php echo $room['capacity']; ?> pers.)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Date</label>
                            <input type="date" name="reservation_date" required min="<?php echo date('Y-m-d'); ?>"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Heure de début</label>
                            <input type="time" name="start_time" required
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Durée</label>
                        <select name="duration" required
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="30">30 minutes</option>
                            <option value="60" selected>1 heure</option>
                            <option value="90">1 heure 30</option>
                            <option value="120">2 heures</option>
                            <option value="180">3 heures</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Titre de la réunion</label>
                        <input type="text" name="title" required
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Ex: Réunion d'équipe projet">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Description</label>
                        <textarea name="description" rows="3"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Détails de la réunion..."></textarea>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Participants</label>
                        <input type="text" name="participants"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Noms des participants (séparés par des virgules)">
                    </div>

                    <button type="submit" name="create_reservation"
                        class="w-full bg-blue-600 text-white py-3 rounded-lg font-medium hover:bg-blue-700 transition">
                        <i class="fas fa-save mr-2"></i>Créer la réservation
                    </button>
                </form>
            </div>

            <!-- Mes Réservations -->
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-xl font-semibold text-gray-800 mb-4">
                    <i class="fas fa-calendar-alt mr-2 text-green-600"></i>Mes Réservations Récentes
                </h3>

                <div class="space-y-4 max-h-96 overflow-y-auto">
                    <?php if (empty($recent_reservations)): ?>
                    <div class="text-center text-gray-500 py-8">
                        <i class="fas fa-calendar-times text-4xl mb-3 text-gray-300"></i>
                        <p>Aucune réservation trouvée</p>
                    </div>
                    <?php else: ?>
                    <?php foreach ($recent_reservations as $reservation): ?>
                    <div class="border rounded-lg p-4 hover:bg-gray-50">
                        <div class="flex justify-between items-start mb-2">
                            <div>
                                <h4 class="font-medium text-gray-800"><?php echo $reservation['title']; ?></h4>
                                <p class="text-sm text-gray-600">
                                    <i class="fas fa-door-open mr-1"></i>
                                    <?php echo $reservation['room_name']; ?> - <?php echo $reservation['floor']; ?>
                                </p>
                            </div>
                            <span class="px-2 py-1 text-xs rounded-full 
                                        <?php 
                                        echo match($reservation['status']) {
                                            'confirmed' => 'bg-green-100 text-green-800',
                                            'pending' => 'bg-yellow-100 text-yellow-800',
                                            'cancelled' => 'bg-red-100 text-red-800',
                                            default => 'bg-gray-100 text-gray-800'
                                        };
                                        ?>">
                                <?php echo ucfirst($reservation['status']); ?>
                            </span>
                        </div>

                        <div class="flex justify-between items-center">
                            <div class="text-sm text-gray-600">
                                <p>
                                    <i class="fas fa-calendar mr-1"></i>
                                    <?php echo formatDate($reservation['reservation_date']); ?>
                                </p>
                                <p>
                                    <i class="fas fa-clock mr-1"></i>
                                    <?php echo formatTime($reservation['start_time']) . ' - ' . formatTime($reservation['end_time']); ?>
                                </p>
                            </div>

                            <?php if ($reservation['status'] === 'confirmed' && strtotime($reservation['reservation_date']) >= strtotime(date('Y-m-d'))): ?>
                            <form method="POST" class="inline"
                                onsubmit="return confirm('Êtes-vous sûr de vouloir annuler cette réservation ?')">
                                <input type="hidden" name="reservation_id" value="<?php echo $reservation['id']; ?>">
                                <button type="submit" name="cancel_reservation"
                                    class="text-red-500 hover:text-red-700 text-sm">
                                    <i class="fas fa-times"></i> Annuler
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="mt-4 pt-4 border-t">
                    <a href="my_reservations.php" class="text-blue-600 hover:text-blue-800 font-medium">
                        <i class="fas fa-arrow-right mr-1"></i>Voir toutes mes réservations
                    </a>
                </div>
            </div>
        </div>

        <!-- Salles Disponibles -->
        <div class="mt-8 bg-white rounded-xl shadow-md p-6">
            <h3 class="text-xl font-semibold text-gray-800 mb-4">
                <i class="fas fa-door-open mr-2 text-purple-600"></i>Salles Disponibles
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach ($rooms as $room): ?>
                <?php
                    // Récupérer les équipements de la salle
                    $stmt = $conn->prepare("
                        SELECT e.name FROM equipment e
                        JOIN room_equipment re ON e.id = re.equipment_id
                        WHERE re.room_id = ?
                    ");
                    $stmt->execute([$room['id']]);
                    $room_equipment = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    ?>

                <div class="border rounded-lg p-4 card-hover">
                    <div class="flex justify-between items-start mb-3">
                        <h4 class="font-medium text-gray-800"><?php echo $room['name']; ?></h4>
                        <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded">
                            <?php echo $room['floor']; ?>
                        </span>
                    </div>

                    <div class="flex items-center mb-3">
                        <i class="fas fa-users text-gray-500 mr-2"></i>
                        <span class="text-sm text-gray-600"><?php echo $room['capacity']; ?> personnes</span>
                    </div>

                    <?php if (!empty($room_equipment)): ?>
                    <div class="mb-3">
                        <p class="text-sm text-gray-600 mb-1">Équipements:</p>
                        <div class="flex flex-wrap gap-1">
                            <?php foreach ($room_equipment as $equip): ?>
                            <span class="text-xs bg-gray-100 px-2 py-1 rounded"><?php echo $equip; ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($room['description']): ?>
                    <p class="text-sm text-gray-600 mb-3"><?php echo $room['description']; ?></p>
                    <?php endif; ?>

                    <button onclick="selectRoom(<?php echo $room['id']; ?>, '<?php echo addslashes($room['name']); ?>')"
                        class="w-full bg-blue-100 text-blue-600 py-2 rounded-lg hover:bg-blue-200 transition text-sm">
                        <i class="fas fa-calendar-plus mr-1"></i>Sélectionner
                    </button>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white py-8 mt-12">
        <div class="container mx-auto px-4 text-center">
            <div class="flex items-center justify-center space-x-2 mb-4">
                <i class="fas fa-calendar-alt text-2xl"></i>
                <h3 class="text-xl font-bold">Reservation de salle</h3>
            </div>
            <p class="text-gray-400">&copy; 2025 Reservation de salle. Tous droits réservés.</p>
        </div>
    </footer>

    <script>
    function selectRoom(roomId, roomName) {
        // Sélectionner la salle dans le formulaire
        const roomSelect = document.querySelector('select[name="room_id"]');
        roomSelect.value = roomId;

        // Scroll vers le formulaire
        document.querySelector('form').scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });

        // Animation pour mettre en évidence
        roomSelect.style.boxShadow = '0 0 0 3px rgba(59, 130, 246, 0.3)';
        setTimeout(() => {
            roomSelect.style.boxShadow = '';
        }, 2000);
    }

    // Auto-refresh pour les stats (optionnel)
    setInterval(() => {
        // Vous pouvez ajouter une fonction AJAX pour rafraîchir les statistiques
    }, 300000); // 5 minutes
    </script>
</body>

</html>