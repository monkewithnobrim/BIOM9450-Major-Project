<?php
// logout.php: provides interface for user to logout and clear their session data

// loads the auth functionality to ensure the user is logged in
require_once __DIR__ . '/auth.php';

// check if the request submitted was using POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);            // return an error if not
    exit('Use the logout button.');     // exit and display error message in browser window
}

// clear the session data if successful
$_SESSION = [];
// however since all the data might have not been removed yet - cookies need to be cleared
// php function: gets the current session cookie
$p = session_get_cookie_params();
// php function: create, update or delete stored cookies
// deleting cookie this time by setting the expiry time to be in the past
// php function: to set the time
setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
// php function: destroys the data associated with the current session on the server
session_destroy();
// helper function: redirecting the user to the login page
redirect_to('login.php');