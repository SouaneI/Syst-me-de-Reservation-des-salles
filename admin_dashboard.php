<?php
// admin_dashboard.php - Dashboard pour les administrateurs
require_once 'config/database.php';

SessionManager::requireAdmin();

$db = new Database();
$conn = $db->getConnection();
$user = SessionManager::getUser();

$success = '';
$error = '';

// Fonctions d'aide pour le formatage (au cas où elles ne seraient pas définies ailleurs)
if (!function_exists('sanitize')) {
    function sanitize($data) {
        return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('formatDate')) {
    function formatDate($date) {
        return date('d/m/Y', strtotime($date));
    }
}

if (!function_exists('formatTime')) {
    function formatTime($time) {
        return date('H:i', strtotime($time));
    }
}

// Traitement des actions administrateur
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_room'])) {
        // Ajout d'une nouvelle salle
        $name = sanitize($_POST['room_name']);
        $description = sanitize($_POST['room_description']);
        $floor = sanitize($_POST['room_floor']);
        $capacity = intval($_POST['room_capacity']);
        $equipment_ids = $_POST['equipment'] ?? [];
        
        try {
            $conn->beginTransaction();
            
            // Insérer la salle
            $stmt = $conn->prepare("INSERT INTO rooms (name, description, floor, capacity) VALUES (?, ?, ?, ?)");
            $stmt->execute([$name, $description, $floor, $capacity]);
            $room_id = $conn->lastInsertId();
            
            // Associer les équipements
            if (!empty($equipment_ids)) {
                $stmt = $conn->prepare("INSERT INTO room_equipment (room_id, equipment_id) VALUES (?, ?)");
                foreach ($equipment_ids as $equipment_id) {
                    $stmt->execute([$room_id, $equipment_id]);
                }
            }
            
            $conn->commit();
            $success = 'Salle ajoutée avec succès!';
        } catch (PDOException $e) {
            $conn->rollBack();
            $error = 'Erreur lors de l\'ajout de la salle.';
        }
    } elseif (isset($_POST['update_room_status'])) {
        // Mise à jour du statut d'une salle
        $room_id = intval($_POST['room_id']);
        $status = $_POST['status'];
        
        $stmt = $conn->prepare("UPDATE rooms SET status = ? WHERE id = ?");
        if ($stmt->execute([$status, $room_id])) {
            $success = 'Statut de la salle mis à jour!';
        } else {
            $error = 'Erreur lors de la mise à jour.';
        }
    } elseif (isset($_POST['confirm_reservation'])) {
        // Confirmation d'une réservation
        $reservation_id = intval($_POST['reservation_id']);
        
        $stmt = $conn->prepare("UPDATE reservations SET status = 'confirmed', confirmed_at = NOW(), confirmed_by = ? WHERE id = ? AND status = 'pending'");
        if ($stmt->execute([$user['id'], $reservation_id])) {
            $success = 'Réservation confirmée avec succès!';
            
            // Envoyer une notification à l'utilisateur (optionnel)
            $stmt = $conn->prepare("
                INSERT INTO notifications (user_id, title, message, type, created_at) 
                SELECT r.user_id, 'Réservation confirmée', 
                       CONCAT('Votre réservation \"', r.title, '\" pour le ', DATE_FORMAT(r.reservation_date, '%d/%m/%Y'), ' a été confirmée.'),
                       'success', NOW()
                FROM reservations r WHERE r.id = ?
            ");
            $stmt->execute([$reservation_id]);
        } else {
            $error = 'Erreur lors de la confirmation.';
        }
    } elseif (isset($_POST['cancel_reservation'])) {
        // Annulation d'une réservation
        $reservation_id = intval($_POST['reservation_id']);
        $cancel_reason = sanitize($_POST['cancel_reason'] ?? '');
        
        $stmt = $conn->prepare("UPDATE reservations SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?, cancel_reason = ? WHERE id = ?");
        if ($stmt->execute([$user['id'], $cancel_reason, $reservation_id])) {
            $success = 'Réservation annulée avec succès!';
            
            // Envoyer une notification à l'utilisateur
            $stmt = $conn->prepare("
                INSERT INTO notifications (user_id, title, message, type, created_at) 
                SELECT r.user_id, 'Réservation annulée', 
                       CONCAT('Votre réservation \"', r.title, '\" pour le ', DATE_FORMAT(r.reservation_date, '%d/%m/%Y'), ' a été annulée.', 
                              CASE WHEN ? != '' THEN CONCAT(' Raison: ', ?) ELSE '' END),
                       'error', NOW()
                FROM reservations r WHERE r.id = ?
            ");
            $stmt->execute([$cancel_reason, $cancel_reason, $reservation_id]);
        } else {
            $error = 'Erreur lors de l\'annulation.';
        }
    } elseif (isset($_POST['update_user_status'])) {
        // Mise à jour du statut utilisateur
        $user_id = intval($_POST['user_id']);
        $status = $_POST['status'];
        
        $stmt = $conn->prepare("UPDATE users SET status = ? WHERE id = ?");
        if ($stmt->execute([$status, $user_id])) {
            $success = 'Statut utilisateur mis à jour!';
        } else {
            $error = 'Erreur lors de la mise à jour.';
        }
    }
}

// Récupération des données pour le dashboard admin
try {
    // Vérifier et ajouter les colonnes manquantes si nécessaire
    try {
        $conn->exec("ALTER TABLE reservations ADD COLUMN confirmed_at DATETIME DEFAULT NULL");
    } catch (PDOException $e) {
        // La colonne existe déjà, continuer
    }
    
    try {
        $conn->exec("ALTER TABLE reservations ADD COLUMN confirmed_by INT DEFAULT NULL");
    } catch (PDOException $e) {
        // La colonne existe déjà, continuer
    }
    
    try {
        $conn->exec("ALTER TABLE reservations ADD COLUMN cancelled_at DATETIME DEFAULT NULL");
    } catch (PDOException $e) {
        // La colonne existe déjà, continuer
    }
    
    try {
        $conn->exec("ALTER TABLE reservations ADD COLUMN cancelled_by INT DEFAULT NULL");
    } catch (PDOException $e) {
        // La colonne existe déjà, continuer
    }
    
    try {
        $conn->exec("ALTER TABLE reservations ADD COLUMN cancel_reason TEXT DEFAULT NULL");
    } catch (PDOException $e) {
        // La colonne existe déjà, continuer
    }

    // Statistiques générales
    $stmt = $conn->prepare("
        SELECT 
            (SELECT COUNT(*) FROM rooms WHERE status = 'active') as active_rooms,
            (SELECT COUNT(*) FROM users WHERE status = 'active' AND role = 'client') as active_users,
            (SELECT COUNT(*) FROM reservations WHERE reservation_date = CURDATE() AND status = 'confirmed') as today_reservations,
            (SELECT COUNT(*) FROM reservations WHERE reservation_date > CURDATE() AND status = 'confirmed') as upcoming_reservations,
            (SELECT COUNT(*) FROM reservations WHERE status = 'pending') as pending_reservations,
            (SELECT COUNT(*) FROM reservations WHERE status = 'cancelled') as cancelled_reservations
    ");
    $stmt->execute();
    $admin_stats = $stmt->fetch();

    // Réservations en attente (priorité)
    $stmt = $conn->prepare("
        SELECT r.*, ro.name as room_name, u.first_name, u.last_name, u.email
        FROM reservations r
        JOIN rooms ro ON r.room_id = ro.id
        JOIN users u ON r.user_id = u.id
        WHERE r.status = 'pending'
        ORDER BY r.created_at ASC
        LIMIT 20
    ");
    $stmt->execute();
    $pending_reservations = $stmt->fetchAll();

    // Toutes les réservations récentes
    $stmt = $conn->prepare("
        SELECT r.*, ro.name as room_name, u.first_name, u.last_name, u.email,
               admin.first_name as confirmed_by_name, admin.last_name as confirmed_by_lastname
        FROM reservations r
        JOIN rooms ro ON r.room_id = ro.id
        JOIN users u ON r.user_id = u.id
        LEFT JOIN users admin ON r.confirmed_by = admin.id
        ORDER BY r.created_at DESC
        LIMIT 50
    ");
    $stmt->execute();
    $all_reservations = $stmt->fetchAll();

    // Salles et leur statut (avec vérification de l'existence de la table)
    try {
        $stmt = $conn->prepare("SELECT * FROM rooms ORDER BY name");
        $stmt->execute();
        $rooms = $stmt->fetchAll();
    } catch (PDOException $e) {
        $rooms = [];
        if (strpos($e->getMessage(), "doesn't exist") !== false) {
            $error .= ' Table rooms manquante.';
        }
    }

    // Utilisateurs
    try {
        $stmt = $conn->prepare("SELECT * FROM users WHERE role = 'client' ORDER BY created_at DESC LIMIT 20");
        $stmt->execute();
        $recent_users = $stmt->fetchAll();
    } catch (PDOException $e) {
        $recent_users = [];
        if (strpos($e->getMessage(), "role") !== false) {
            // Si la colonne role n'existe pas, utiliser une requête plus simple
            $stmt = $conn->prepare("SELECT * FROM users ORDER BY created_at DESC LIMIT 20");
            $stmt->execute();
            $recent_users = $stmt->fetchAll();
        }
    }

    // Équipements disponibles
    try {
        $stmt = $conn->prepare("SELECT * FROM equipment ORDER BY name");
        $stmt->execute();
        $equipment = $stmt->fetchAll();
    } catch (PDOException $e) {
        $equipment = [];
        // Table equipment optionnelle
    }

    // Statistiques d'utilisation par salle
    try {
        $stmt = $conn->prepare("
            SELECT ro.name, ro.id, COUNT(r.id) as reservation_count
            FROM rooms ro
            LEFT JOIN reservations r ON ro.id = r.room_id AND r.status = 'confirmed' AND r.reservation_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            WHERE ro.status = 'active'
            GROUP BY ro.id, ro.name
            ORDER BY reservation_count DESC
        ");
        $stmt->execute();
        $room_usage = $stmt->fetchAll();
    } catch (PDOException $e) {
        $room_usage = [];
    }

    // Statistiques des réservations par statut
    try {
        $stmt = $conn->prepare("
            SELECT status, COUNT(*) as count
            FROM reservations
            WHERE reservation_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY status
        ");
        $stmt->execute();
        $reservation_stats = $stmt->fetchAll();
    } catch (PDOException $e) {
        $reservation_stats = [];
    }

} catch (PDOException $e) {
    $error = 'Erreur lors du chargement des données: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - RoomReserve</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
    .card-hover {
        transition: all 0.3s ease;
    }

    .card-hover:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
    }

    .admin-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    }

    .pulse-animation {
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0% {
            box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7);
        }

        70% {
            box-shadow: 0 0 0 10px rgba(239, 68, 68, 0);
        }

        100% {
            box-shadow: 0 0 0 0 rgba(239, 68, 68, 0);
        }
    }
    </style>
</head>

<body class="bg-gray-50">
    <!-- Header Admin -->
    <header class="admin-header text-white shadow-lg">
        <div class="container mx-auto px-4 py-4 flex justify-between items-center">
            <div class="flex items-center space-x-4">
                <div class="flex items-center space-x-2">
                    <i class="fas fa-shield-alt text-2xl"></i>
                    <h1 class="text-2xl font-bold">Reserve de Salle Admin</h1>
                </div>
                <span class="text-white/70">|</span>
                <span class="text-white/90">Panneau d'administration</span>
            </div>

            <div class="flex items-center space-x-4">
                <!-- Notification des réservations en attente -->
                <?php if ($admin_stats['pending_reservations'] > 0): ?>
                <div class="flex items-center space-x-2 bg-red-500 px-3 py-1 rounded-full pulse-animation">
                    <i class="fas fa-clock"></i>
                    <span class="text-sm font-medium"><?php echo $admin_stats['pending_reservations']; ?> en
                        attente</span>
                </div>
                <?php endif; ?>

                <div class="flex items-center space-x-2">
                    <i class="fas fa-user-shield"></i>
                    <span><?php echo $user['first_name'] . ' ' . $user['last_name']; ?></span>
                </div>
                <a href="logout.php"
                    class="bg-white/20 backdrop-blur px-4 py-2 rounded-lg hover:bg-white/30 transition">
                    <i class="fas fa-sign-out-alt"></i> Déconnexion
                </a>
            </div>
        </div>
    </header>

    <!-- Messages -->
    <?php if ($success): ?>
    <div class="container mx-auto px-4 mt-4">
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg flex items-center">
            <i class="fas fa-check-circle mr-2"></i>
            <span><?php echo $success; ?></span>
            <button onclick="this.parentElement.style.display='none'" class="ml-auto">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="container mx-auto px-4 mt-4">
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg flex items-center">
            <i class="fas fa-exclamation-triangle mr-2"></i>
            <span><?php echo $error; ?></span>
            <button onclick="this.parentElement.style.display='none'" class="ml-auto">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Main Content -->
    <main class="container mx-auto px-4 py-8">
        <!-- Welcome Section -->
        <div class="mb-8">
            <h2 class="text-3xl font-bold text-gray-800 mb-2">
                Tableau de Bord Administrateur
            </h2>
            <p class="text-gray-600">Gérez les salles, utilisateurs et réservations</p>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-6 gap-4 mb-8">
            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-blue-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Salles actives</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $admin_stats['active_rooms'] ?? 0; ?>
                        </h3>
                    </div>
                    <i class="fas fa-door-open text-blue-500 text-2xl"></i>
                </div>
            </div>

            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-green-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Utilisateurs actifs</p>
                        <h3 class="text-2xl font-bold text-gray-800"><?php echo $admin_stats['active_users'] ?? 0; ?>
                        </h3>
                    </div>
                    <i class="fas fa-users text-green-500 text-2xl"></i>
                </div>
            </div>

            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-yellow-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Aujourd'hui</p>
                        <h3 class="text-2xl font-bold text-gray-800">
                            <?php echo $admin_stats['today_reservations'] ?? 0; ?></h3>
                    </div>
                    <i class="fas fa-calendar-day text-yellow-500 text-2xl"></i>
                </div>
            </div>

            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-purple-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">À venir</p>
                        <h3 class="text-2xl font-bold text-gray-800">
                            <?php echo $admin_stats['upcoming_reservations'] ?? 0; ?></h3>
                    </div>
                    <i class="fas fa-calendar-alt text-purple-500 text-2xl"></i>
                </div>
            </div>

            <div
                class="bg-white p-6 rounded-xl shadow-md border-l-4 border-red-500 card-hover <?php echo ($admin_stats['pending_reservations'] > 0) ? 'pulse-animation' : ''; ?>">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">En attente</p>
                        <h3 class="text-2xl font-bold text-red-600">
                            <?php echo $admin_stats['pending_reservations'] ?? 0; ?></h3>
                    </div>
                    <i class="fas fa-clock text-red-500 text-2xl"></i>
                </div>
            </div>

            <div class="bg-white p-6 rounded-xl shadow-md border-l-4 border-gray-500 card-hover">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Annulées</p>
                        <h3 class="text-2xl font-bold text-gray-800">
                            <?php echo $admin_stats['cancelled_reservations'] ?? 0; ?></h3>
                    </div>
                    <i class="fas fa-times-circle text-gray-500 text-2xl"></i>
                </div>
            </div>
        </div>

        <!-- Réservations en attente (priorité) -->
        <?php if (!empty($pending_reservations)): ?>
        <div class="bg-red-50 border border-red-200 rounded-xl p-6 mb-8">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-semibold text-red-800">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    Réservations en attente de confirmation
                </h3>
                <span class="bg-red-500 text-white px-3 py-1 rounded-full text-sm font-medium">
                    <?php echo count($pending_reservations); ?> réservation(s)
                </span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-4">
                <?php foreach ($pending_reservations as $reservation): ?>
                <div class="bg-white border border-red-200 rounded-lg p-4 shadow-sm">
                    <div class="flex justify-between items-start mb-3">
                        <div>
                            <h4 class="font-semibold text-gray-800">
                                <?php echo htmlspecialchars($reservation['title']); ?></h4>
                            <p class="text-sm text-gray-600">
                                Par
                                <?php echo htmlspecialchars($reservation['first_name'] . ' ' . $reservation['last_name']); ?>
                            </p>
                        </div>
                        <span class="px-2 py-1 bg-yellow-100 text-yellow-800 text-xs rounded-full">
                            En attente
                        </span>
                    </div>

                    <div class="text-sm text-gray-600 mb-4 space-y-1">
                        <p><i class="fas fa-door-open mr-1 text-blue-500"></i>
                            <?php echo htmlspecialchars($reservation['room_name']); ?></p>
                        <p><i class="fas fa-calendar mr-1 text-green-500"></i>
                            <?php echo date('d/m/Y', strtotime($reservation['reservation_date'])); ?></p>
                        <p><i class="fas fa-clock mr-1 text-purple-500"></i>
                            <?php echo date('H:i', strtotime($reservation['start_time'])) . ' - ' . date('H:i', strtotime($reservation['end_time'])); ?>
                        </p>
                        <p><i class="fas fa-user mr-1 text-gray-400"></i>
                            <?php echo htmlspecialchars($reservation['email']); ?></p>
                    </div>

                    <?php if ($reservation['description']): ?>
                    <p class="text-sm text-gray-700 bg-gray-50 p-2 rounded mb-4">
                        <i class="fas fa-comment mr-1"></i>
                        <?php echo htmlspecialchars($reservation['description']); ?>
                    </p>
                    <?php endif; ?>

                    <div class="flex space-x-2">
                        <!-- Bouton Confirmer -->
                        <form method="POST" class="flex-1">
                            <input type="hidden" name="reservation_id" value="<?php echo $reservation['id']; ?>">
                            <button type="submit" name="confirm_reservation"
                                onclick="return confirm('Confirmer cette réservation ?')"
                                class="w-full bg-green-500 text-white py-2 px-3 rounded text-sm font-medium hover:bg-green-600 transition flex items-center justify-center">
                                <i class="fas fa-check mr-1"></i> Confirmer
                            </button>
                        </form>

                        <!-- Bouton Annuler -->
                        <button
                            onclick="showCancelModal(<?php echo $reservation['id']; ?>, '<?php echo htmlspecialchars($reservation['title']); ?>')"
                            class="flex-1 bg-red-500 text-white py-2 px-3 rounded text-sm font-medium hover:bg-red-600 transition flex items-center justify-center">
                            <i class="fas fa-times mr-1"></i> Annuler
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tabs Navigation -->
        <div class="border-b border-gray-200 mb-8">
            <nav class="flex space-x-8">
                <button class="tab-button py-4 px-1 border-b-2 font-medium text-sm border-blue-500 text-blue-600"
                    data-tab="overview">
                    <i class="fas fa-tachometer-alt mr-2"></i>Vue d'ensemble
                </button>
                <button
                    class="tab-button py-4 px-1 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700"
                    data-tab="reservations">
                    <i class="fas fa-calendar-check mr-2"></i>Toutes les réservations
                </button>
                <button
                    class="tab-button py-4 px-1 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700"
                    data-tab="rooms">
                    <i class="fas fa-door-open mr-2"></i>Gestion des salles
                </button>
                <button
                    class="tab-button py-4 px-1 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700"
                    data-tab="users">
                    <i class="fas fa-users mr-2"></i>Utilisateurs
                </button>
                <button
                    class="tab-button py-4 px-1 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700"
                    data-tab="statistics">
                    <i class="fas fa-chart-bar mr-2"></i>Statistiques
                </button>
            </nav>
        </div>

        <!-- Tab Content: Vue d'ensemble -->
        <div id="overview-content" class="tab-content">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- Graphique d'utilisation des salles -->
                <div class="bg-white rounded-xl shadow-md p-6">
                    <h3 class="text-xl font-semibold text-gray-800 mb-4">
                        <i class="fas fa-chart-pie mr-2 text-green-600"></i>Utilisation des salles (30 derniers jours)
                    </h3>

                    <div class="h-80">
                        <canvas id="roomUsageChart"></canvas>
                    </div>
                </div>

                <!-- Graphique des réservations par statut -->
                <div class="bg-white rounded-xl shadow-md p-6">
                    <h3 class="text-xl font-semibold text-gray-800 mb-4">
                        <i class="fas fa-chart-doughnut mr-2 text-purple-600"></i>Réservations par statut (30 derniers
                        jours)
                    </h3>

                    <div class="h-80">
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab Content: Toutes les réservations -->
        <div id="reservations-content" class="tab-content hidden">
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-xl font-semibold text-gray-800 mb-4">
                    <i class="fas fa-calendar-check mr-2 text-purple-600"></i>Toutes les réservations
                </h3>

                <div class="overflow-x-auto">
                    <table class="w-full table-auto">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Utilisateur</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Salle</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Titre</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Date</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Heure</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Statut</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (empty($all_reservations)): ?>
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                                    <i class="fas fa-calendar-times text-4xl mb-3 text-gray-300"></i>
                                    <p>Aucune réservation trouvée</p>
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($all_reservations as $reservation): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-sm">
                                    <div>
                                        <p class="font-medium text-gray-800">
                                            <?php echo htmlspecialchars($reservation['first_name'] . ' ' . $reservation['last_name']); ?>
                                        </p>
                                        <p class="text-gray-500"><?php echo htmlspecialchars($reservation['email']); ?>
                                        </p>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-800">
                                    <?php echo htmlspecialchars($reservation['room_name']); ?></td>
                                <td class="px-4 py-3 text-sm text-gray-800">
                                    <?php echo htmlspecialchars($reservation['title'] ?? 'Sans titre'); ?></td>
                                <td class="px-4 py-3 text-sm text-gray-800">
                                    <?php echo date('d/m/Y', strtotime($reservation['reservation_date'])); ?></td>
                                <td class="px-4 py-3 text-sm text-gray-800">
                                    <?php echo date('H:i', strtotime($reservation['start_time'])) . ' - ' . date('H:i', strtotime($reservation['end_time'])); ?>
                                </td>
                                <td class="px-4 py-3 text-sm">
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
                                    <?php if (!empty($reservation['confirmed_by_name'])): ?>
                                    <p class="text-xs text-gray-500 mt-1">
                                        Par
                                        <?php echo htmlspecialchars($reservation['confirmed_by_name'] . ' ' . $reservation['confirmed_by_lastname']); ?>
                                    </p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-sm">
                                    <div class="flex flex-col space-y-2">
                                        <?php if ($reservation['status'] === 'pending'): ?>
                                        <!-- Boutons pour réservations en attente -->
                                        <div class="flex space-x-1">
                                            <form method="POST" class="flex-1">
                                                <input type="hidden" name="reservation_id"
                                                    value="<?php echo $reservation['id']; ?>">
                                                <button type="submit" name="confirm_reservation"
                                                    onclick="return confirm('Confirmer cette réservation ?')"
                                                    class="w-full bg-green-500 text-white px-2 py-1 rounded text-xs hover:bg-green-600 transition flex items-center justify-center"
                                                    title="Confirmer la réservation">
                                                    <i class="fas fa-check mr-1"></i>Confirmer
                                                </button>
                                            </form>
                                            <button
                                                onclick="showCancelModal(<?php echo $reservation['id']; ?>, '<?php echo htmlspecialchars($reservation['title'] ?? 'Sans titre'); ?>')"
                                                class="flex-1 bg-red-500 text-white px-2 py-1 rounded text-xs hover:bg-red-600 transition flex items-center justify-center"
                                                title="Annuler la réservation">
                                                <i class="fas fa-times mr-1"></i>Annuler
                                            </button>
                                        </div>

                                        <?php elseif ($reservation['status'] === 'confirmed'): ?>
                                        <!-- Actions pour réservations confirmées -->
                                        <div class="flex flex-col space-y-1">
                                            <div class="flex items-center text-green-600 text-xs">
                                                <i class="fas fa-check-circle mr-1"></i>
                                                <span>Confirmée</span>
                                            </div>
                                            <?php if (!empty($reservation['confirmed_by_name'])): ?>
                                            <div class="text-xs text-gray-500">
                                                Par
                                                <?php echo htmlspecialchars($reservation['confirmed_by_name'] . ' ' . $reservation['confirmed_by_lastname']); ?>
                                            </div>
                                            <?php endif; ?>
                                            <!-- Bouton d'annulation pour réservations confirmées -->
                                            <button
                                                onclick="showCancelModal(<?php echo $reservation['id']; ?>, '<?php echo htmlspecialchars($reservation['title'] ?? 'Sans titre'); ?>')"
                                                class="bg-red-500 text-white px-2 py-1 rounded text-xs hover:bg-red-600 transition flex items-center justify-center"
                                                title="Annuler cette réservation">
                                                <i class="fas fa-ban mr-1"></i>Annuler
                                            </button>
                                        </div>

                                        <?php elseif ($reservation['status'] === 'cancelled'): ?>
                                        <!-- Actions pour réservations annulées -->
                                        <div class="flex flex-col space-y-1">
                                            <div class="flex items-center text-red-600 text-xs">
                                                <i class="fas fa-times-circle mr-1"></i>
                                                <span>Annulée</span>
                                            </div>
                                            <?php if (!empty($reservation['cancel_reason'])): ?>
                                            <button
                                                onclick="showReasonModal('<?php echo htmlspecialchars($reservation['cancel_reason']); ?>')"
                                                class="text-blue-500 hover:text-blue-700 text-xs flex items-center"
                                                title="Voir la raison">
                                                <i class="fas fa-info-circle mr-1"></i>Voir raison
                                            </button>
                                            <?php endif; ?>
                                        </div>

                                        <?php else: ?>
                                        <!-- Statut inconnu -->
                                        <span class="text-gray-500 text-xs">
                                            <?php echo ucfirst($reservation['status']); ?>
                                        </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab Content: Gestion des salles -->
        <div id="rooms-content" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- Ajouter une salle -->
                <div class="bg-white rounded-xl shadow-md p-6">
                    <h3 class="text-xl font-semibold text-gray-800 mb-4">
                        <i class="fas fa-plus-circle mr-2 text-green-600"></i>Ajouter une salle
                    </h3>

                    <form method="POST" class="space-y-4">
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Nom de la salle</label>
                            <input type="text" name="room_name" required
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-gray-700 font-medium mb-2">Étage</label>
                                <select name="room_floor" required
                                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                                    <option value="">Sélectionner</option>
                                    <option value="Rez-de-chaussée">Rez-de-chaussée</option>
                                    <option value="1er étage">1er étage</option>
                                    <option value="2ème étage">2ème étage</option>
                                    <option value="3ème étage">3ème étage</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-gray-700 font-medium mb-2">Capacité</label>
                                <input type="number" name="room_capacity" min="1" required
                                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            </div>
                        </div>

                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Équipements</label>
                            <div class="grid grid-cols-2 gap-2">
                                <?php foreach ($equipment as $equip): ?>
                                <div class="flex items-center">
                                    <input type="checkbox" name="equipment[]" value="<?php echo $equip['id']; ?>"
                                        id="equip_<?php echo $equip['id']; ?>" class="mr-2">
                                    <label
                                        for="equip_<?php echo $equip['id']; ?>"><?php echo htmlspecialchars($equip['name']); ?></label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Description</label>
                            <textarea name="room_description" rows="3"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"></textarea>
                        </div>

                        <button type="submit" name="add_room"
                            class="w-full bg-green-600 text-white py-3 rounded-lg font-medium hover:bg-green-700 transition">
                            <i class="fas fa-save mr-2"></i>Ajouter la salle
                        </button>
                    </form>
                </div>

                <!-- Liste des salles -->
                <div class="bg-white rounded-xl shadow-md p-6">
                    <h3 class="text-xl font-semibold text-gray-800 mb-4">
                        <i class="fas fa-list mr-2 text-blue-600"></i>Salles existantes
                    </h3>

                    <div class="space-y-3 max-h-96 overflow-y-auto">
                        <?php foreach ($rooms as $room): ?>
                        <div class="border rounded-lg p-4">
                            <div class="flex justify-between items-start mb-2">
                                <div>
                                    <h4 class="font-medium text-gray-800"><?php echo htmlspecialchars($room['name']); ?>
                                    </h4>
                                    <p class="text-sm text-gray-600">
                                        <?php echo htmlspecialchars($room['floor']); ?> -
                                        <?php echo $room['capacity']; ?> personnes
                                    </p>
                                </div>
                                <div class="flex items-center space-x-2">
                                    <span class="px-2 py-1 text-xs rounded-full 
                                            <?php 
                                            echo match($room['status']) {
                                                'active' => 'bg-green-100 text-green-800',
                                                'inactive' => 'bg-red-100 text-red-800',
                                                'maintenance' => 'bg-yellow-100 text-yellow-800',
                                                default => 'bg-gray-100 text-gray-800'
                                            };
                                            ?>">
                                        <?php echo ucfirst($room['status']); ?>
                                    </span>

                                    <form method="POST" class="inline">
                                        <input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">
                                        <select name="status" onchange="this.form.submit()"
                                            class="text-xs border rounded px-2 py-1">
                                            <option value="active"
                                                <?php echo $room['status'] === 'active' ? 'selected' : ''; ?>>Active
                                            </option>
                                            <option value="inactive"
                                                <?php echo $room['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive
                                            </option>
                                            <option value="maintenance"
                                                <?php echo $room['status'] === 'maintenance' ? 'selected' : ''; ?>>
                                                Maintenance</option>
                                        </select>
                                        <input type="hidden" name="update_room_status" value="1">
                                    </form>
                                </div>
                            </div>

                            <?php if ($room['description']): ?>
                            <p class="text-sm text-gray-600 mt-2"><?php echo htmlspecialchars($room['description']); ?>
                            </p>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab Content: Utilisateurs -->
        <div id="users-content" class="tab-content hidden">
            <div class="bg-white rounded-xl shadow-md p-6">
                <h3 class="text-xl font-semibold text-gray-800 mb-4">
                    <i class="fas fa-users mr-2 text-indigo-600"></i>Gestion des utilisateurs
                </h3>

                <div class="overflow-x-auto">
                    <table class="w-full table-auto">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Nom complet</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Email</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Nom d'utilisateur</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Inscription</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Statut</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($recent_users as $user_item): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-sm font-medium text-gray-800">
                                    <?php echo htmlspecialchars($user_item['first_name'] . ' ' . $user_item['last_name']); ?>
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-800">
                                    <?php echo htmlspecialchars($user_item['email']); ?></td>
                                <td class="px-4 py-3 text-sm text-gray-800">
                                    <?php echo htmlspecialchars($user_item['username']); ?></td>
                                <td class="px-4 py-3 text-sm text-gray-800">
                                    <?php echo date('d/m/Y', strtotime($user_item['created_at'])); ?></td>
                                <td class="px-4 py-3 text-sm">
                                    <span
                                        class="px-2 py-1 text-xs rounded-full 
                                            <?php echo $user_item['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <?php echo ucfirst($user_item['status']); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-sm">
                                    <form method="POST" class="inline">
                                        <input type="hidden" name="user_id" value="<?php echo $user_item['id']; ?>">
                                        <select name="status" onchange="this.form.submit()"
                                            class="text-xs border rounded px-2 py-1">
                                            <option value="active"
                                                <?php echo $user_item['status'] === 'active' ? 'selected' : ''; ?>>Actif
                                            </option>
                                            <option value="inactive"
                                                <?php echo $user_item['status'] === 'inactive' ? 'selected' : ''; ?>>
                                                Inactif</option>
                                        </select>
                                        <input type="hidden" name="update_user_status" value="1">
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab Content: Statistiques -->
        <div id="statistics-content" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <div class="bg-white rounded-xl shadow-md p-6">
                    <h3 class="text-xl font-semibold text-gray-800 mb-4">
                        <i class="fas fa-chart-bar mr-2 text-orange-600"></i>Réservations par jour de la semaine
                    </h3>
                    <div class="h-80">
                        <canvas id="weeklyChart"></canvas>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-md p-6">
                    <h3 class="text-xl font-semibold text-gray-800 mb-4">
                        <i class="fas fa-chart-line mr-2 text-red-600"></i>Évolution mensuelle
                    </h3>
                    <div class="h-80">
                        <canvas id="monthlyChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal d'annulation -->
    <div id="cancelModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900" id="cancelModalTitle">
                        Annuler la réservation
                    </h3>
                    <button onclick="closeCancelModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <form method="POST" id="cancelForm">
                    <input type="hidden" name="reservation_id" id="cancelReservationId">

                    <div class="mb-4">
                        <p class="text-sm text-gray-600 mb-2">Réservation à annuler :</p>
                        <p class="font-medium text-gray-800" id="cancelReservationInfo"></p>
                    </div>

                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Raison de l'annulation (optionnel)
                        </label>
                        <textarea name="cancel_reason" rows="3"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-red-500"
                            placeholder="Expliquer la raison de l'annulation..."></textarea>
                    </div>

                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeCancelModal()"
                            class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md hover:bg-gray-400 transition">
                            Annuler
                        </button>
                        <button type="submit" name="cancel_reservation"
                            class="px-4 py-2 bg-red-500 text-white rounded-md hover:bg-red-600 transition">
                            <i class="fas fa-times mr-1"></i> Confirmer l'annulation
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal pour voir la raison d'annulation -->
    <div id="reasonModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">
                        <i class="fas fa-info-circle text-blue-500 mr-2"></i>Raison de l'annulation
                    </h3>
                    <button onclick="closeReasonModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <div class="mb-4">
                    <p class="text-gray-700 bg-gray-50 p-3 rounded" id="reasonContent"></p>
                </div>

                <div class="flex justify-end">
                    <button type="button" onclick="closeReasonModal()"
                        class="px-4 py-2 bg-blue-500 text-white rounded-md hover:bg-blue-600 transition">
                        Fermer
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white py-8 mt-12">
        <div class="container mx-auto px-4 text-center">
            <div class="flex items-center justify-center space-x-2 mb-4">
                <i class="fas fa-shield-alt text-2xl"></i>
                <h3 class="text-xl font-bold">Reservation de Salle</h3>
            </div>
            <p class="text-gray-400">&copy; 2025 Reserve de Salle. Panneau d'administration.</p>
        </div>
    </footer>

    <script>
    // Gestion des onglets
    document.addEventListener('DOMContentLoaded', function() {
        const tabs = document.querySelectorAll('.tab-button');
        const contents = document.querySelectorAll('.tab-content');

        tabs.forEach(tab => {
            tab.addEventListener('click', function() {
                const targetTab = this.getAttribute('data-tab');

                // Réinitialiser tous les onglets
                tabs.forEach(t => {
                    t.classList.remove('border-blue-500', 'text-blue-600');
                    t.classList.add('border-transparent', 'text-gray-500');
                });

                // Activer l'onglet cliqué
                this.classList.remove('border-transparent', 'text-gray-500');
                this.classList.add('border-blue-500', 'text-blue-600');

                // Cacher tous les contenus
                contents.forEach(content => {
                    content.classList.add('hidden');
                });

                // Afficher le contenu correspondant
                document.getElementById(targetTab + '-content').classList.remove('hidden');
            });
        });

        // Graphique d'utilisation des salles
        const roomUsageCtx = document.getElementById('roomUsageChart').getContext('2d');
        new Chart(roomUsageCtx, {
            type: 'doughnut',
            data: {
                labels: [
                    <?php echo implode(',', array_map(function($r) { return "'" . addslashes($r['name']) . "'"; }, $room_usage)); ?>
                ],
                datasets: [{
                    data: [
                        <?php echo implode(',', array_column($room_usage, 'reservation_count')); ?>
                    ],
                    backgroundColor: [
                        '#3B82F6', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6',
                        '#06B6D4', '#84CC16', '#F97316', '#EC4899', '#6366F1'
                    ],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            usePointStyle: true
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.label + ': ' + context.parsed + ' réservations';
                            }
                        }
                    }
                }
            }
        });

        // Graphique des réservations par statut
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        const statusData = <?php echo json_encode($reservation_stats); ?>;
        const statusLabels = statusData.map(item => {
            const labels = {
                'confirmed': 'Confirmées',
                'pending': 'En attente',
                'cancelled': 'Annulées'
            };
            return labels[item.status] || item.status;
        });
        const statusCounts = statusData.map(item => item.count);

        new Chart(statusCtx, {
            type: 'pie',
            data: {
                labels: statusLabels,
                datasets: [{
                    data: statusCounts,
                    backgroundColor: ['#10B981', '#F59E0B', '#EF4444'],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            usePointStyle: true
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = ((context.parsed / total) * 100).toFixed(1);
                                return context.label + ': ' + context.parsed + ' (' + percentage +
                                    '%)';
                            }
                        }
                    }
                }
            }
        });

        // Graphique hebdomadaire
        const weeklyCtx = document.getElementById('weeklyChart').getContext('2d');
        new Chart(weeklyCtx, {
            type: 'bar',
            data: {
                labels: ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'],
                datasets: [{
                    label: 'Réservations',
                    data: [12, 19, 15, 25, 22, 8, 5],
                    backgroundColor: '#3B82F6',
                    borderColor: '#2563EB',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });

        // Graphique mensuel
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        new Chart(monthlyCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun'],
                datasets: [{
                    label: 'Réservations',
                    data: [65, 75, 80, 95, 85, 90],
                    borderColor: '#EF4444',
                    backgroundColor: 'rgba(239, 68, 68, 0.1)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    });

    // Fonction pour afficher le modal d'annulation
    function showCancelModal(reservationId, reservationTitle) {
        document.getElementById('cancelReservationId').value = reservationId;
        document.getElementById('cancelReservationInfo').textContent = reservationTitle;
        document.getElementById('cancelModal').classList.remove('hidden');
    }

    // Fonction pour fermer le modal d'annulation
    function closeCancelModal() {
        document.getElementById('cancelModal').classList.add('hidden');
        document.getElementById('cancelForm').reset();
    }

    // Fonction pour afficher le modal de raison d'annulation
    function showReasonModal(reason) {
        document.getElementById('reasonContent').textContent = reason;
        document.getElementById('reasonModal').classList.remove('hidden');
    }

    // Fonction pour fermer le modal de raison
    function closeReasonModal() {
        document.getElementById('reasonModal').classList.add('hidden');
    }

    // Fermer les modals en cliquant à l'extérieur
    window.onclick = function(event) {
        const cancelModal = document.getElementById('cancelModal');
        const reasonModal = document.getElementById('reasonModal');

        if (event.target == cancelModal) {
            closeCancelModal();
        }
        if (event.target == reasonModal) {
            closeReasonModal();
        }
    }

    // Gestion des formulaires de confirmation avec animation
    document.addEventListener('submit', function(e) {
        if (e.target.querySelector('button[name="confirm_reservation"]')) {
            const button = e.target.querySelector('button[name="confirm_reservation"]');
            if (button) {
                button.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>Confirmation...';
                button.disabled = true;
            }
        }
    });
    </script>
</body>

</html>