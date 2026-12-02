<?php
// auth.php: ensures that only authorised users can access the website and enforces the 30 mins timeout
// directly stops users from entering a page into the url and be taken there
// provides overall security to each page

// loads the session functionality
// if this file does not load execution stops
require_once __DIR__ . '/session.php';

// is the user logged out or has the session expired (past 30 mins)
if (empty($_SESSION['practitioner_id']) || time() - ($_SESSION['last_activity'] ?? 0) > 1800) {
    $_SESSION = [];                 // removing all stored session data - user information
    session_regenerate_id(true);    // assigning a new session id and deletes the old one (login.php)
    redirect_to('login.php');       // redirects user to the login page (session.php)
}

// resets the inactivity timer
// records the last time the user was active on the site
$_SESSION['last_activity'] = time();