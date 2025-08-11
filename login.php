<?php
// login.php - Formulaire de connexion
require_once 'config/database.php';

$db = new Database();
$conn = $db->getConnection();
$error = '';
$success = '';

SessionManager::start();

// Si l'utilisateur est déjà connecté, rediriger
if (SessionManager::isLoggedIn()) {
    $user = SessionManager::getUser();
    if ($user['role'] === 'admin') {
        header('Location: admin_dashboard.php');
    } else {
        header('Location: client_dashboard.php');
    }
    exit();
}

// Traitement du formulaire de connexion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = sanitize($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username) || empty($password)) {
        $error = 'Veuillez remplir tous les champs.';
    } else {
        try {
            $stmt = $conn->prepare("SELECT * FROM users WHERE (username = ? OR email = ?) AND status = 'active'");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                SessionManager::login($user);
                
                // Redirection selon le rôle
                if ($user['role'] === 'admin') {
                    header('Location: admin_dashboard.php');
                } else {
                    header('Location: client_dashboard.php');
                }
                exit();
            } else {
                $error = 'Identifiants incorrects.';
            }
        } catch (PDOException $e) {
            $error = 'Erreur de connexion à la base de données.';
        }
    }
}

// Traitement du formulaire d'inscription
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $username = sanitize($_POST['reg_username']);
    $email = sanitize($_POST['reg_email']);
    $first_name = sanitize($_POST['first_name']);
    $last_name = sanitize($_POST['last_name']);
    $password = $_POST['reg_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($username) || empty($email) || empty($first_name) || empty($last_name) || empty($password)) {
        $error = 'Veuillez remplir tous les champs.';
    } elseif ($password !== $confirm_password) {
        $error = 'Les mots de passe ne correspondent pas.';
    } elseif (strlen($password) < 6) {
        $error = 'Le mot de passe doit contenir au moins 6 caractères.';
    } else {
        try {
            // Vérifier si l'utilisateur existe déjà
            $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);
            
            if ($stmt->fetch()) {
                $error = 'Ce nom d\'utilisateur ou email existe déjà.';
            } else {
                // Créer le nouvel utilisateur
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (username, email, first_name, last_name, password, role) VALUES (?, ?, ?, ?, ?, 'client')");
                
                if ($stmt->execute([$username, $email, $first_name, $last_name, $hashed_password])) {
                    $success = 'Compte créé avec succès! Vous pouvez maintenant vous connecter.';
                } else {
                    $error = 'Erreur lors de la création du compte.';
                }
            }
        } catch (PDOException $e) {
            $error = 'Erreur de base de données: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - Reservation de salle</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    .gradient-bg {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    }

    .form-container {
        backdrop-filter: blur(10px);
        background: rgba(255, 255, 255, 0.95);
    }
    </style>
</head>

<body class="gradient-bg min-h-screen flex items-center justify-center py-12 px-4">
    <div class="max-w-md w-full space-y-8">
        <!-- Header -->
        <div class="text-center">
            <div class="flex items-center justify-center space-x-2 mb-4">
                <i class="fas fa-calendar-alt text-4xl text-white"></i>
                <h1 class="text-4xl font-bold text-white">Reservation de salle</h1>
            </div>
            <p class="text-white/80">Système de réservation de salles</p>
        </div>

        <!-- Messages -->
        <?php if ($error): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg">
            <i class="fas fa-exclamation-triangle mr-2"></i>
            <?php echo $error; ?>
        </div>
        <?php endif; ?>

        <?php if ($success): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg">
            <i class="fas fa-check-circle mr-2"></i>
            <?php echo $success; ?>
        </div>
        <?php endif; ?>

        <!-- Tabs -->
        <div class="form-container rounded-xl shadow-2xl p-8">
            <div class="flex mb-6">
                <button id="login-tab"
                    class="flex-1 py-3 px-4 text-center font-medium rounded-l-lg bg-blue-600 text-white">
                    <i class="fas fa-sign-in-alt mr-2"></i>Connexion
                </button>
                <button id="register-tab"
                    class="flex-1 py-3 px-4 text-center font-medium rounded-r-lg bg-gray-200 text-gray-700 hover:bg-gray-300">
                    <i class="fas fa-user-plus mr-2"></i>Inscription
                </button>
            </div>

            <!-- Formulaire de connexion -->
            <form id="login-form" method="POST" class="space-y-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">
                        <i class="fas fa-user mr-2"></i>Nom d'utilisateur ou Email
                    </label>
                    <input type="text" name="username" required
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Saisissez votre nom d'utilisateur ou email">
                </div>

                <div>
                    <label class="block text-gray-700 font-medium mb-2">
                        <i class="fas fa-lock mr-2"></i>Mot de passe
                    </label>
                    <input type="password" name="password" required
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Saisissez votre mot de passe">
                </div>

                <button type="submit" name="login"
                    class="w-full bg-blue-600 text-white py-3 rounded-lg font-medium hover:bg-blue-700 transition">
                    <i class="fas fa-sign-in-alt mr-2"></i>Se connecter
                </button>
            </form>

            <!-- Formulaire d'inscription -->
            <form id="register-form" method="POST" class="space-y-4 hidden">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Prénom</label>
                        <input type="text" name="first_name" required
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="Votre prénom">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Nom</label>
                        <input type="text" name="last_name" required
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="Votre nom">
                    </div>
                </div>

                <div>
                    <label class="block text-gray-700 font-medium mb-2">Nom d'utilisateur</label>
                    <input type="text" name="reg_username" required
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Choisissez un nom d'utilisateur">
                </div>

                <div>
                    <label class="block text-gray-700 font-medium mb-2">Email</label>
                    <input type="email" name="reg_email" required
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Votre adresse email">
                </div>

                <div>
                    <label class="block text-gray-700 font-medium mb-2">Mot de passe</label>
                    <input type="password" name="reg_password" required
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Minimum 6 caractères">
                </div>

                <div>
                    <label class="block text-gray-700 font-medium mb-2">Confirmer le mot de passe</label>
                    <input type="password" name="confirm_password" required
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                        placeholder="Confirmez votre mot de passe">
                </div>

                <button type="submit" name="register"
                    class="w-full bg-green-600 text-white py-3 rounded-lg font-medium hover:bg-green-700 transition">
                    <i class="fas fa-user-plus mr-2"></i>Créer un compte
                </button>
            </form>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const loginTab = document.getElementById('login-tab');
        const registerTab = document.getElementById('register-tab');
        const loginForm = document.getElementById('login-form');
        const registerForm = document.getElementById('register-form');

        loginTab.addEventListener('click', function() {
            loginTab.classList.remove('bg-gray-200', 'text-gray-700');
            loginTab.classList.add('bg-blue-600', 'text-white');
            registerTab.classList.remove('bg-blue-600', 'text-white');
            registerTab.classList.add('bg-gray-200', 'text-gray-700');

            loginForm.classList.remove('hidden');
            registerForm.classList.add('hidden');
        });

        registerTab.addEventListener('click', function() {
            registerTab.classList.remove('bg-gray-200', 'text-gray-700');
            registerTab.classList.add('bg-green-600', 'text-white');
            loginTab.classList.remove('bg-blue-600', 'text-white');
            loginTab.classList.add('bg-gray-200', 'text-gray-700');

            registerForm.classList.remove('hidden');
            loginForm.classList.add('hidden');
        });
    });
    </script>
</body>

</html>