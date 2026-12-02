<?php
// send_email.php: handles the auto sending of email to the director using phpmailer

// allows the phpmailer class to be referenced without writing the full namespace
use PHPMailer\PHPMailer\PHPMailer;

// helper function: sends a refusal notification using gmail smtp (simple mail transfer proctcol) - automatically
// takes email, subject, bodu and config (with email setup)
// returns boolean: true of send is successful, fail otherwise
function send_refusal_email(string $director, string $subject, string $body, array $config): bool {
    // stores the file path to the composer autoload - phpmailer
    // __DIR__ is the directory of the current php file
    $autoload = __DIR__ . '/vendor/autoload.php';
    // check if autoload is saved
    if (!is_file($autoload)) {
        error_log('CareCode email unavailable: PHPMailer is not installed.');
        return false;   // stops the function so no email sent
    }
    // get credentials from the existing local configuration file
    $username = trim($config['mail_username'] ?? '');                       // trim whitespace - default to empty string
    $password = str_replace(' ', '', $config['mail_app_password'] ?? '');   // removes the white spaces between the password
    // checks if the email format is valid or if the password is empty
    // auto email function unavailable
    // filter_var: php function (provide email and it will check for you)
    if (!filter_var($username, FILTER_VALIDATE_EMAIL) || $password === '') {
        error_log('CareCode automatic email function unavailable.');
        return false;
    }
    // attempts to configure phpmailer and send the email
    try {
        // load the composer autoloader so phpmailer class can be accessed
        require_once $autoload;
        // creates an object using phpmailer class (contains various properties)
        // true enables exceptions when sending fails - so it can be caught in the try block
        $mail = new PHPMailer(true);
        // use gmail's smtp server rather than the local php mail function
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';         // gmail's smtp server as the outgoing mail server
        $mail->SMTPAuth = true;                 // tells phpmailer that auth is required to connect
        $mail->Username = $username;            // provides username
        $mail->Password = $password;            // provides password
        // encrypt the connection using starttls
        // protect the creds from being intercepted and read when travelling between php and gmail server
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;                      // port for smtp email submission
        $mail->Timeout = 10;                    // timeout set to 10s
        $mail->CharSet = 'UTF-8';               // character encoding for special characters
        $mail->setFrom($username, 'CareCode');  // set sender email display name
        $mail->addAddress($director);           // set the director's email
        $mail->Subject = $subject;
        $mail->Body = $body;
        // send the email using gmail's smtp server
        // returns true if smtp server accepts the email
        return $mail->send();
    } catch (Throwable $e) {
        // record the error withouut the creds
        error_log('CareCode automatic email failed: ' . get_class($e));
        return false;   // returning false so dispense_save.php can display status message
    }
}