<?php
// login.php: provides interface for user to login and authenticates users by verifying their username and password with the database and starting a php session if correct
// retrieves the users information through POST request and validates the format
// prepares an sql statement to get user's stored info to verify it against the info entered by the user

// loads the auth functionality to ensure the user is logged in
require_once __DIR__ . '/session.php';
// connecting to the medication db
require_once __DIR__ . '/db.php';

// variables used in the login form
$error = '';        // stores the error message if login is unsuccessful
$username = '';     // stores the username entered by the user

// check to see if user is already logged in and their session time has not ended -> redirect to homepage
if (!empty($_SESSION['practitioner_id']) && time() - ($_SESSION['last_activity'] ?? 0) <= 1800) {
    redirect_to('index.php');
}

// checks if the login form has been sent using POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // gets the username and password sent through the form
    // $_post[]: gets the username submitted through the html form
    // ?? null: return null if the username does not exist
    // pass: $username = $_post[username]
    // fail: $username = empty
    $username = is_string($_POST['username'] ?? null) ? $_POST['username'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $error = 'Invalid username or password.';

    // php function: searching a string for a pattern
    // check if the username contains whitespaces
    // \s is the whitespace and u enables utf-8 processing
    if (preg_match('/\s/', $username)) {
        $error = 'Username must not contain whitespace.';
    }
    // validates the username and password before checking it in the database
    elseif (
        $username !== '' &&                                 // username is not empty
        preg_match('/^[^\p{C}]+$/u', $username) === 1 &&    // characters don't belong to the unicode (\n, \t)
        mb_strlen($username, 'UTF-8') <= 30 &&              // limits username to 30 characters
        $password !== '' &&                                 // password is not empty
        strlen($password) <= 4096                           // limits password to 4096 bytes
    ) {
        // php function: prepare sql statement to get user's details
        // helps to prevent sql injection from users
        // ? acts as a placeholder for the username
        // $conn stores the connection between php and db
        $stmt = $conn->prepare(
            'SELECT practitioner_id, full_name, password_hash, role
             FROM practitioner
             WHERE username = ?'
        );
        // binds the username to the sql placeholder
        // s specifies that the username is a string
        $stmt->bind_param('s', $username);
        // execute the sql command
        $stmt->execute();
        // info gets sent as associative array
        // gets the users information from the array and stores it
        $user = $stmt->get_result()->fetch_assoc();

        // if the user exists verify the password against the stored password hash
        if ($user && password_verify($password, $user['password_hash'])) {
            // generate a new session id
            session_regenerate_id(true);
            // store the session information
            $_SESSION = [
                'practitioner_id' => (int)$user['practitioner_id'],
                'full_name' => $user['full_name'],
                'role' => $user['role'],
                'last_activity' => time()   // records the time of login (used for timeout)
            ];
            // redirect the user to the homepage
            redirect_to('index.php');
        }
    }
}
?>

<!-- html code for the login page -->
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <!-- scaling the page so that it fits to the device -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- title displayed in the browser tab -->
    <title>Sign in | CareCode</title>
    <!-- load css style -->
    <link rel="stylesheet" href="style.css">
</head>
<!-- applies login page styling -->
<body class="login-page">
    <!-- container for the login box -->
    <div class="login-shell">
        <main class="login-panel">
            <!-- displays the website logo and name -->
            <!-- clicking the logo redirects to the login page as the user has not signed in yet -->
            <a class="brand" href="login.php">
                <img class="brand-mark" src="images/logo.png" alt="" width="48" height="48">
                <span class="brand-text">
                    <span class="brand-name">CareCode</span>
                    <span class="brand-tagline">Medication Management</span>
                </span>
            </a>
            <!-- login heading and instructions -->
            <h2>Sign in</h2>
            <p class="muted">Enter your username and password to continue</p>
            <!-- displays an error message if login is unsuccessful -->
            <?php if ($error): ?>
                <p role="alert"><?= h($error) ?></p>
            <?php endif; ?>
            <!-- submits the login credentials to login.php using POST -->
            <form method="post">
                <!-- username input -->
                <!-- value: repopulates the previously entered username if unsuccessful -->
                <label for="username">Username</label>
                <input
                    id="username"
                    name="username"
                    maxlength="30"
                    autocomplete="username"
                    required
                    value="<?= h($username) ?>"
                >
                <!-- password input  -->
                <!-- type="password" masks the entered characters -->
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    autocomplete="current-password"
                    required
                >
                <!-- submits the login form when clicked -->
                <button type="submit">Sign in</button>
            </form>
        </main>
    </div>
</body>
</html>