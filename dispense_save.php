<?php
// dispensing_save.php: processes, validates and save medication administration outcomes into the database on the server side
// gets the submitted data form from dispsensing.php and performs server slide validation to ensure submitted information is acceptable
// update the database with the submitted data form using the prepared sql statement
// handles automatic emails for medication refusal calling the functions defined in send_email.php

// loads the auth functionality to ensure the user is logged in
require_once __DIR__ . '/auth.php';
// connecting to the medication db
require_once __DIR__ . '/db.php';
// loads validation functions
require_once __DIR__ . '/validation.php';
// loads the automatic email function
require_once __DIR__ . '/send_email.php';

// check if the request was sent as POST - processes the correct files
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);        // incorrect method used error
    exit('POST required.');         // error message
}

// retrieve the submitted POST information
// $post: php superglobal associative array that contains data submitted to the server through an http POST
// ?? null: if admin_id exists and is not NULL get its value --> otherwise use NULL
// filter_var php function: validate if integer (boolean function)
// get medication admin id
$adminId = filter_var($_POST['admin_id'] ?? null, FILTER_VALIDATE_INT);
// get patient id -> null if empty
$patientId = filter_var($_POST['patient_id'] ?? null, FILTER_VALIDATE_INT);
// get date -> empty = null
$date = is_string($_POST['date'] ?? null) ? $_POST['date'] : '';
// get the medication round associated with the medication being given
$round = is_string($_POST['round'] ?? null) ? $_POST['round'] : '';
// get the selected round filter from dropdown
$viewRound = is_string($_POST['view_round'] ?? null) ? $_POST['view_round'] : $round;
// get medication outcome
$status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
// get additional notes -> trimming white spaces before and after
$notes = is_string($_POST['notes'] ?? null) ? trim($_POST['notes']) : '';
// defining valid round and status
$rounds = ['morning', 'afternoon', 'evening'];
$statuses = ['given', 'refused', 'fasting', 'no stock', 'ceased'];
// building the html url based on the selections of the user for them to be redirect to later
// http_build_query: converts and array into a url encoded query string
$url = 'dispensing.php?' . http_build_query([
    'date' => $date,
    'round' => $viewRound,
    'patient_id' => $patientId
]);

// php function: removes variables and elements from the array
// remove the medication refusal warning message and generated email hyperlink
// clearing previous notification data before processing a new medical adminstration
unset($_SESSION['round_warning'], $_SESSION['round_mailto']);

// server slide validation of the information before updating the db
// if any true then validation failed -> error message
if (
    !$adminId || $adminId < 1 ||                                            // wrong or invalid id
    !$patientId || $patientId < 1 ||
    validate_date($date, 'Date', true) ||                                   // helper function: validate date
    validate_in_list($round, $rounds, 'round') ||                           // helper function: validate round options
    !in_array($viewRound, ['all', $round], true) ||                         // validate selected round
    validate_in_list($status, $statuses, 'status') ||                       // helper function: validate status options
    !is_string($_POST['notes'] ?? '') || mb_strlen($notes, 'UTF-8') > 255   // validate medication notes is a string and < 255
) {
    // invalide submission -> error message displayed
    $_SESSION['round_message'] = 'Invalid outcome or schedule. Nothing was saved.';
    // redirects the user back to dispensing.php but with the previous date, round and patient - helper function
    redirect_to($url);
}

// get the user id from session data
$practitioner = (int) $_SESSION['practitioner_id'];
// php function: get the current date and time
$time = date('Y-m-d H:i:s');
// tracks if the medication outcome as been successfully saved
// initial not saved
$saved = false;

// attempting to update the medication admin record
try {
    // $conn: db connection
    // $stmt: stores prepared sql statement
    // ? acts as a placeholder
    $stmt = $conn->prepare(
        // update: modify medication admin table
        // join: medication admin with order table using order id
        // set: what columns to update
        // nullif: compares 2 values and if they are equal return null -> storing notes
        // where: which records can be updated -> and: every condition must be satisfied
        "UPDATE medication_administration a
         JOIN medication_order o ON a.order_id = o.order_id
         SET a.status = ?, a.practitioner_id = ?,
             a.administered_at = ?, a.notes = NULLIF(?, '')
         WHERE a.admin_id = ? AND a.scheduled_date = ?
               AND o.patient_id = ? AND o.round = ?
               AND a.status = 'pending'"
    );
    // binding the php variables to the ? in the sql query
    // sissisis: data type of each variable
    $stmt->bind_param('sissisis', $status, $practitioner, $time, $notes, $adminId, $date, $patientId, $round);
    // execute sql query
    $stmt->execute();
    // affected_rows: sql function -> how many db rows were affected by the query
    // expecting to update one row
    $saved = $stmt->affected_rows === 1;
    // close the query
    $stmt->close();
    // stores success or fail message for if the record was updated
    $_SESSION['round_message'] = $saved
        ? 'Medication outcome saved.'
        : 'Record already completed or no longer matches this round. No changes made.';
}
// handles sql errors that occur while updating the record
catch (mysqli_sql_exception $e) {
    // record technical db error (php side)
    error_log('Dispensing update failed: ' . $e->getMessage());
    // store error message to be displayed
    $_SESSION['round_message'] = 'Unable to save outcome. Check the record before retrying.';
}

// if medication was refused as refused
if ($saved && $status === 'refused') {
    try {
        // get the email from the administrator account -> limit 1: query to only return one row
        $result = $conn->query("SELECT email FROM practitioner WHERE username = 'admin' AND role = 'administrator' LIMIT 1");
        // get the email from the result query
        $director = $result->fetch_assoc()['email'] ?? '';

        // check if the email has a valid format
        if (filter_var($director, FILTER_VALIDATE_EMAIL)) {
            // populate email subject line
            $subject = 'Medication refusal notification';
            // populate email body
            // \r\n: new line within the email
            // ucfirst(): captilises the first character
            $body = "Dear Facility Director,\r\n\r\n" .
                "A medication refusal has been recorded in CareCode.\r\n\r\n" .
                'Patient ID: ' . $patientId . "\r\n" .
                'Practitioner: ' . $_SESSION['full_name'] . "\r\n" .
                'Scheduled date: ' . $date . "\r\n" .
                'Round: ' . ucfirst($round) . "\r\n";

            // attempt automatic email sending after the refusal has been saved
            // using helper function in send_email.php
            if (send_refusal_email($director, $subject, $body, $config)) {
                // if successful record message to be displayed
                $_SESSION['round_message'] = 'Refusal recorded. Notification sent to the facility director.';
            } // otherwise auto email failed record failed message to be displayed
            else {
                // keep the saved refusal and provide a manual fallback if sending fails
                $_SESSION['round_warning'] = 'Refusal recorded. Automatic email notification could not be confirmed.';
                // fall back to manually send email
                // rawurlencode(): php function to encode characters and spaces in the url
                $_SESSION['round_mailto'] = 'mailto:' . $director .
                    '?subject=' . rawurlencode($subject) .
                    '&body=' . rawurlencode($body);
            }
        } else {
            // handles invalid director email
            $_SESSION['round_warning'] = 'Refusal recorded. The director email address is missing or invalid.';
        }
    }
    // handles db errors when getting director's email
    catch (mysqli_sql_exception $e) {
        // record the error message
        // $e: exception object with error information
        // getmessage(): gets the error message within the object
        error_log('Director email lookup failed: ' . $e->getMessage());
        // store error message to be displayed
        $_SESSION['round_warning'] = 'Refusal recorded. Unable to retrieve the director email address. Please notify the director manually.';
    }
}
// redirects the user back to dispensing.php but with the previous date, round and patient
redirect_to($url);