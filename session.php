<?php
// session.php: initialise and configure php sessions and provides helper functions

// check to see if a session has been started using php function: returns the current session status
// options: disabled, none and active
if (session_status() === PHP_SESSION_NONE) {
    // php function: enables strict session mode to reject uninitialised session id
    // 1 turns it on / 0 turns it off
    ini_set('session.use_strict_mode', '1');
    // php function: setting the security parameters
    session_set_cookie_params([
        'httponly' => true,         // prevents js from accessing the cookie
        'samesite' => 'Lax',        // restricts cookies from being sent through cross site requests
        // cookies to be sent over HTTPS only
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
    ]);
    // php function: starting a new session
    session_start();
}

// php function: setting a default timezone -> used for time functions
date_default_timezone_set('Australia/Sydney');
// php function: tells the browers not to store a cached copy of the page
header('Cache-Control: no-store');

// helper function: converting special html characters into their safe text equvialent
// example: when special characters like ' is entered by the user it is treated as ordinary text than it being part of the html syntax
function h($value) {
    // using the php function to convert special html characters into html entities
    // advantage: easier to read and customise later if needed
    // converting the value into a string so it is processed as text
    // ent_quotes: converts both single and double quotation marks
    // en_sub: replaces invalid character sequences
    // uft-8: specifies the character encoding used to interpret the text
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// helper function: redirects the user to another page -> $url is the destination
function redirect_to($url) {
    // send HTTP redirect response to the browser
    // true replaces any previously set location header
    // 303 get the browser to get the destination using GET after the POST request
    header('Location: ' . $url, true, 303);
    exit;
}