<?php
require_once '../config/config.php';
require_once '../config/database.php';

$role = isset($_GET['role']) ? sanitize($_GET['role']) : 'student';
if (!in_array($role, ['student', 'staff', 'admin'])) {
    $role = 'student';
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if (!verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        $email = sanitize($_POST['email']);
        $password = $_POST['password'];

        if (empty($email) || empty($password)) {
            $error = 'Please fill in all fields.';
        } else {
            try {
                $db = new Database();

                $stmt = $db->prepare("
                    SELECT u.id, u.email, u.password_hash, u.role, u.is_active,
                           CASE
                               WHEN u.role = 'student' THEN s.first_name
                               WHEN u.role = 'staff' THEN st.first_name
                               WHEN u.role = 'admin' THEN a.first_name
                           END as first_name,
                           CASE
                               WHEN u.role = 'student' THEN s.last_name
                               WHEN u.role = 'staff' THEN st.last_name
                               WHEN u.role = 'admin' THEN a.last_name
                           END as last_name,
                           CASE
                               WHEN u.role = 'student' THEN s.matric_number
                               WHEN u.role = 'staff' THEN st.staff_id
                               ELSE NULL
                           END as user_identifier
                    FROM users u
                    LEFT JOIN students s ON u.id = s.user_id AND u.role = 'student'
                    LEFT JOIN staff st ON u.id = st.user_id AND u.role = 'staff'
                    LEFT JOIN admins a ON u.id = a.user_id AND u.role = 'admin'
                    WHERE u.email = ? AND u.role = ?
                ");

                $stmt->execute([$email, $role]);
                $user = $stmt->fetch();

                if ($user && $password === $user['password_hash']) {
                    if (!$user['is_active']) {
                        $error = 'Your account is inactive. Please contact the administrator.';
                    } else {
                        // Update last login
                        $updateStmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                        $updateStmt->execute([$user['id']]);

                        // Set session variables
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['user_role'] = $user['role'];
                        $_SESSION['user_email'] = $user['email'];
                        $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
                        $_SESSION['user_identifier'] = $user['user_identifier'];

                        // Redirect based on role
                        switch ($user['role']) {
                            case 'student':
                                redirect(SITE_URL . '/student/dashboard.php');
                                break;
                            case 'staff':
                                redirect(SITE_URL . '/staff/dashboard.php');
                                break;
                            case 'admin':
                                redirect(SITE_URL . '/admin/dashboard.php');
                                break;
                        }
                    }
                } else {
                    $error = 'Invalid email or password.';
                }
            } catch (Exception $e) {
                $error = 'An error occurred. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ucfirst($role) ?> Login - Nigerian University Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'nigeria-green': '#008751',
                        'nigeria-dark': '#1a202c'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-gradient-to-br from-nigeria-green to-green-700 min-h-screen flex items-center justify-center">
    <div class="w-full max-w-md">
        <div class="bg-white rounded-lg shadow-xl p-8">
            <div class="text-center mb-8">
                <div class="w-20 h-20 bg-nigeria-green rounded-full flex items-center justify-center mx-auto mb-4">
                    <span class="text-white text-2xl font-bold">NU</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-800"><?= ucfirst($role) ?> Login</h2>
                <p class="text-gray-600 mt-2">Sign in to your account</p>
            </div>

            <?php if ($error): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
                    <?= $error ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded mb-4">
                    <?= $success ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        required
                        value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                        placeholder="Enter your email address"
                    >
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700 mb-2">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                        placeholder="Enter your password"
                    >
                </div>

                <button
                    type="submit"
                    name="login"
                    class="w-full bg-nigeria-green text-white py-2 px-4 rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:ring-offset-2 transition-colors"
                >
                    Sign In
                </button>
            </form>

            <div class="mt-6 text-center">
                <a href="<?= SITE_URL ?>" class="text-nigeria-green hover:text-green-700 text-sm">
                    ← Back to Home
                </a>
            </div>

            <div class="mt-4 text-center">
                <div class="flex justify-center space-x-4 text-sm">
                    <a href="?role=student" class="<?= $role === 'student' ? 'text-nigeria-green font-semibold' : 'text-gray-600 hover:text-nigeria-green' ?>">
                        Student
                    </a>
                    <span class="text-gray-400">|</span>
                    <a href="?role=staff" class="<?= $role === 'staff' ? 'text-nigeria-green font-semibold' : 'text-gray-600 hover:text-nigeria-green' ?>">
                        Staff
                    </a>
                    <span class="text-gray-400">|</span>
                    <a href="?role=admin" class="<?= $role === 'admin' ? 'text-nigeria-green font-semibold' : 'text-gray-600 hover:text-nigeria-green' ?>">
                        Admin
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>