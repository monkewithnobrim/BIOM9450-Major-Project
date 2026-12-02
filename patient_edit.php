<?php
//this loads and executes the auth.php file 
//which is responsible for all the authentication related funcitons

//require_once loads and executes another PHP file once per request
//_DIR_ returns the absolute directory pth of the current PHP file
//. joins two strongs together
require_once __DIR__ . '/auth.php';

//sets default time zone used by PHP's date and time functions
date_default_timezone_set('Australia/Sydney');

//load database connection for saving patient records
// establishes a connection b/w PHP and the MySQL database
require_once __DIR__ . '/db.php';
//loads validation functions 
require_once __DIR__ . '/validation.php';

//success feedback: read the message once and remove it from the session
//// if the message does not exist, assign an empty string
//Retrieves the success message stored in the session and 
//assigns it to the $successMessage variable
$successMessage = $_SESSION['patient_edit_success'] ?? '';
//the success message should only appear once 
//after the practitioner saves their changes
unset($_SESSION['patient_edit_success']);

//patient selection: read the patient ID from the URL
$patientID = filter_input(
    INPUT_GET,
    'patient_id',
    FILTER_VALIDATE_INT, //Specifies that the retrieved value must be a valid integer
    ['options' => ['min_range' => 1, 'max_range' => 2147483647]] //Specify the acceptable integer range
);

//SELECTION VALIDATION: prepare feedback when the ID is missing or invalid
//initially no error message has been assigned
$errorMessage = '';

//checks whether the patient ID failed validation or was not provided
if ($patientID === false || $patientID === null) {
    //assigns an error message if the patient ID is invalid or missing 
    //will be displayed later in the HTML section of the webpage
    $errorMessage = 'Choose a valid patient from the patient list.';
}

//patient lookup: start without a selected patient record
//at this stage, no patient record has been retrieved from the database
$patient = null;

//Checks whether $errorMessage is an empty string (if id is valid)
if ($errorMessage === '') {
    
    //begins a try block containing database operations that could potentially generate an exception
    try {
        //Creates an SQL query and stores it as a string in the $sql variable
        //patient query: retrieve the record matching the selected ID
        //SELECT specifies which columns should be retrieved from the database
        $sql = 'SELECT patient_id, first_name, last_name,
                       date_of_birth, gender, room, admission_date, photo_path
                FROM patient
                WHERE patient_id = ?';

        //prepared statement: supply the patient ID separately from the SQL
        $statement = $conn->prepare($sql);
        $statement->bind_param('i', $patientID);
        //executes the prepared SQL statement
        $statement->execute();

        //patient record: retrieves the result produced by the executed SQL SELECT statement
        $result = $statement->get_result();
        $patient = $result->fetch_assoc();

        //query cleanup: release the result and close the statement
        $result->free();
        $statement->close();

        //PATIENT THAT DOES NOT EXIST feedback: handle an ID that has no matching record
        //checks whether $patient contains null
        if ($patient === null) {
            $errorMessage = 'The selected patient could not be found.';
        }
    //closes the try block and begins the exception-handling block
    } catch (mysqli_sql_exception $error) {
        //error handling: log technical details and prepare user feedback
        error_log('Patient lookup failed: ' . $error->getMessage());
        $errorMessage = 'The patient details could not be loaded. Please try again.';
    }
}

//html output: escape text before displaying it on the page
// Define a function that accepts a string and returns a string
function escapeHtml(string $value): string
{
    // Return the string after converting special HTML characters
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

//EDIT VALIDATION: start with an empty list of field errors
//Initially, the array is empty because the submitted patient details have not yet been validated
$errors = [];

//edit submission: process changes only when the selected patient was loaded
//Checks three conditions before processing the practitioner's changes
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    $errorMessage === '' &&
    $patient !== null) {

    // IDENTIFY WHICH FIELDS CAN BE EDITED: identify the six values the practitioner can change
    $editableFields = [
        'first_name',
        'last_name',
        'date_of_birth',
        'gender',
        'room',
        'admission_date',
    ];

    //submitted values: replace displayed values with the practitioner's edits
    //Loops through each editable field, retrieves its submitted value 
    //and replaces the corresponding value in the $patient associative array
    foreach ($editableFields as $name) {
        //Retrieves the value submitted by the practitioner for the current field
        $value = $_POST[$name] ?? '';
        $patient[$name] = is_string($value) ? clean($value) : '';
    }

    // validate patient details using the shared validation functions

    //Calls the shared validate_date() function to check whether the patient's date of birth is valid
    $birthError = validate_date($patient['date_of_birth'], 'Date of birth');
    //Performs date validation on the patient's admission date, third argument true allows future dates
    $admissionError = validate_date($patient['admission_date'], 'Admission date', true);
    //begins constructing an array containing the results of all six validation checks
    $errors = array_values(array_filter([
        validate_name($patient['first_name'], 'First name'), //calls the shared name validation function
        validate_room($patient['room']), //calls the shared room validation function
        validate_in_list($patient['gender'], ['F', 'M', 'Other'], 'gender'), //checks whether the submitted gender matches one of the permitted values
        $birthError,
        $admissionError
    ]));
    // check the relationship between the two dates
    // checks whether the patient's admission date occurs before their date of birth
    // $birthError === '' checks whether the date of birth passed its individual validation
    //$admissionError === '' checks whether the admission date passed its individual validation
    // $patient['admission_date'] < $patient['date_of_birth'] checks whether the admission date occurs before the date of birth
    if ($birthError === '' && $admissionError === '' &&
        $patient['admission_date'] < $patient['date_of_birth']) {
        $errors[] = 'Admission date must be on or after the date of birth.';
    }

    // validate the optional replacement photo USING THE SHARED VALIDATION FUNCTION
    $photo = $_FILES['photo'] ?? null; //Retrieves the uploaded photograph's file information and stores it in $photo
    $photoValidation = validate_photo($photo); //calls the shared validate_photo() function from validation.php file
    $photoExtension = null; //creates a variable that will eventually store the file extension of the replacement photograph

    //checks whether the validation function returned something other than an empty string
    if ($photoValidation !== '') {
        $errors[] = $photoValidation;
    } elseif ($photo !== null && $photo['error'] === UPLOAD_ERR_OK) {
        // determine the file extension from the validated image type
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($photo['tmp_name']); //determining the actual file type
        //determine the correct file extension based on the detected MIME type
        $photoExtension = $mime === 'image/jpeg' ? 'jpg' : 'png';
    }
}

//patient update: save only when the selected record and edited values are valid
//checks whether the practitioner has submitted the edit form by clicking Save changes
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    $errorMessage === '' && //checks whether $errorMessage is an empty string
    $patient !== null && //check whether the patient exists
    $errors === []) { //checks whether the $errors array is completely empty

    // retain the existing photo unless a replacement is uploaded
    // initialise the photograph variables
    //it is initially null because no new photograph has been permanently saved yet
    $photoPath = $patient['photo_path'];
    $savedPhoto = null;

    try {
    // save the replacement photo if a valid image was uploaded
    // check whether a replacement photograph exists
    if ($photoExtension !== null) {
        $photoDirectory = __DIR__ . '/photos'; //determine the photos folder location

        // check that the photos folder exists
        if (!is_dir($photoDirectory)) {
            throw new RuntimeException('The photos folder is missing.');
        }

        // generate a unique filename for the replacement photo
        $filename = bin2hex(random_bytes(16)) . '.' . $photoExtension;
        $photoPath = 'photos/' . $filename; //constructs the relative path of the replacement photograph
        $destination = $photoDirectory . '/' . $filename;

        // move the uploaded photo into the photos folder
        if (!@move_uploaded_file($photo['tmp_name'], $destination)) {
            throw new RuntimeException('The patient photo could not be saved.');
        }

        // remember the new file in case the database update fails
        $savedPhoto = $destination;
    }

        //update query: change the six editable fields for the selected patient
        // update query: save the edited patient details and photo path
        //Create the SQL UPDATE query
        //SET specifies which database columns should be updated 
        //and what their new values should be
        $sql = 'UPDATE patient
                SET first_name = ?,
                    last_name = ?,
                    date_of_birth = ?,
                    gender = ?,
                    room = ?,
                    admission_date = ?,
                    photo_path = ?
                WHERE patient_id = ?'; //WHERE clause specifies which patient record should be updated

        // prepared statement: bind seven values and the integer patient ID
        $statement = $conn->prepare($sql);
        $statement->bind_param(
            'sssssssi',
            $patient['first_name'],
            $patient['last_name'],
            $patient['date_of_birth'],
            $patient['gender'],
            $patient['room'],
            $patient['admission_date'],
            $photoPath,
            $patientID
        );

        //save operation: run the update and release the statement
        $statement->execute();
        $statement->close();

        //success feedback: store confirmation for the redirected page
        $_SESSION['patient_edit_success'] =
            'Patient details saved successfully. Patient ID: ' . $patientID;

        //redirect: reload the saved record without repeating the POST submission
        header(
            'Location: patient_edit.php?patient_id=' . $patientID,
            true,
            303
        );
        exit;

    } catch (mysqli_sql_exception | RuntimeException $error) {
        // remove the newly uploaded photo if the patient update fails
        //checks two conditions before attempting to delete a photograph
        if ($savedPhoto !== null && is_file($savedPhoto)) {
            if (!@unlink($savedPhoto)) { //attempts to delete the newly saved photograph from the server
                error_log('Could not remove patient photo: ' . $savedPhoto);
            }
        }

        // log technical details for troubleshooting
        error_log('Patient update failed: ' . $error->getMessage());

        // display an error message and retain the edited form values
        $errors[] = 'The patient changes could not be saved. Please try again.';
    }
}

?>
<!doctype html>
<html lang="en">
<!--Begins the section containing information about the webpage-->
<head>
    <!--page setup: support text characters and different screen widths-->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!--browser title: identify the patient editing page-->
    <title>Edit patient</title>
    <!--Connects the HTML document to the external CSS stylesheet-->
    <link rel="stylesheet" href="style.css">
</head>

<!--Begins the section containing the visible webpage content and assigns a CSS class to the body-->
<body class="patient-form-page">
    <!--Include the shared application header-->
    <?php require __DIR__ . '/header.php'; ?>
    <!--main heading of the webpage-->
    <h1>Edit patient</h1>

    <!--success feedback: confirm that the patient update completed-->
    <!--checks whether a success message exists and no general patient retrieval errors have occurred-->
    <?php if ($successMessage !== '' && $errorMessage === ''): ?>
        <p role="status">
            <?= escapeHtml($successMessage) ?> <!--display the success message-->
        </p>
    <?php endif; ?>

    <!--checks whether $errorMessage contains an error message-->
    <?php if ($errorMessage !== ''): ?>
        <!--selection feedback: explain when the patient ID is invalid-->
        <p role="alert"><?= escapeHtml($errorMessage) ?></p>
    <?php else: ?>
        <!--patient edit section: show the selected patient's existing details-->
        <p>Patient ID: <?= escapeHtml((string) $patient['patient_id']) ?></p>
        <?php if ($errors !== []): ?> <!--Checks whether the $errors array is not empty-->
            <!--edit feedback VALIDATION: display each field validation error above the form-->
            <!--Creates an HTML container that groups all the error messages together-->
            <div role="alert">
                <p>Please correct the following:</p> <!--displays a message instructing the practitioner to review the errors listed below-->

                <ul>
                    <?php foreach ($errors as $error): ?> <!--loops through every error message stored in the $errors array-->
                        <li><?= escapeHtml($error) ?></li> <!--each time the foreach loop executes, another list item is generated-->
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!--patient edit form: submit patient details and optional replacement photo-->
        <!--enctype="multipart/form-data" enables photograph uploads-->
        <form class="patient-form"
            action="patient_edit.php?patient_id=<?= (int) $patient['patient_id'] ?>"
            method="post"
            enctype="multipart/form-data" 
        >
            <!--first name: display the current value and limit entry to 40 characters-->
            <p>
                <label for="first_name">First name</label>
                <input
                    type="text"
                    id="first_name"
                    name="first_name"
                    maxlength="40"
                    value="<?= escapeHtml($patient['first_name']) ?>"
                    required
                >
            </p>

            <!--last name: display the current value and limit entry to 40 characters-->
            <p>
                <label for="last_name">Last name</label>
                <input
                    type="text"
                    id="last_name"
                    name="last_name"
                    maxlength="40"
                    value="<?= escapeHtml($patient['last_name']) ?>"
                    required
                >
            </p>

            <!--date of birth: display the patient's current date of birth-->
            <p>
                <label for="date_of_birth">Date of birth</label>
                <input
                    type="date"
                    id="date_of_birth"
                    name="date_of_birth"
                    value="<?= escapeHtml($patient['date_of_birth']) ?>"
                    required
                >
            </p>

            <!--gender: select the value currently stored in Nathan's database-->
            <p>
                <label for="gender">Gender</label>
                <select id="gender" name="gender" required>
                    <option value="">Select gender</option>

                    <option value="F"
                        <?= $patient['gender'] === 'F' ? 'selected' : '' ?>>
                        Female
                    </option>

                    <option value="M"
                        <?= $patient['gender'] === 'M' ? 'selected' : '' ?>>
                        Male
                    </option>

                    <option value="Other"
                        <?= $patient['gender'] === 'Other' ? 'selected' : '' ?>>
                        Other
                    </option>
                </select>
            </p>

            <!--room: display the current room and allow up to 10 characters-->
            <p>
                <label for="room">Room</label>
                <input
                    type="text"
                    id="room"
                    name="room"
                    maxlength="10"
                    value="<?= escapeHtml($patient['room']) ?>"
                    required
                >
            </p>

            <!--admission date: display the patient's current admission date-->
            <p>
                <label for="admission_date">Admission date</label>
                <input
                    type="date"
                    id="admission_date"
                    name="admission_date"
                    value="<?= escapeHtml($patient['admission_date']) ?>"
                    required
                >
            </p>

            <!--current photo: display the patient's existing photograph if available-->
            <p>
                <label>Current patient photo</label> <!--Displays text identifying the patient's current photograph-->
                <!--Retrieve the photograph path-->
                <!-- is_file(__DIR__ . '/' . $currentPhoto) chekcs whether the photograph actually exists-->
                <?php
                $currentPhoto = $patient['photo_path'] ?? '';
                ?>
                <?php if (
                    preg_match('/^photos\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png)$/i', $currentPhoto) &&
                    is_file(__DIR__ . '/' . $currentPhoto) 
                ): ?>
                <!--Displaying the photograph-->
                    <img
                        src="<?= escapeHtml($currentPhoto) ?>"
                        alt="Current patient photo"
                        width="120"
                    >
                <!--Handling patients without photographs-->
                <?php else: ?>
                    <span>No photo available</span>
                <?php endif; ?>
            </p>

            <!--replacement photo: allow the practitioner to optionally update the existing photograph-->
            <p>
                <label for="photo">Change patient photo (optional)</label>
                <!--Create a file input-->
                <!--Specify accepted image formats-->
                <input
                    type="file"
                    id="photo"
                    name="photo"
                    accept="image/jpeg,image/png" 
                    aria-describedby="photo_hint"
                >
                <small id="photo_hint">
                    Leave empty to retain the current photo. JPG or PNG, maximum 2 MB.
                    <?php if ($errors !== []): ?> <!--Checks whether the $errors array is not empty-->
                        Please select your replacement photo again if required.
                    <?php endif; ?>
                </small>
            </p>

            <!--edit controls: submit changes or return to the patient list-->
            <div class="form-actions">
                <button type="submit">Save changes</button>

                <!--cancel button: return to the patient list without submitting changes-->
                <button class="secondary"
                    type="button"
                    onclick="window.location.href='patient_search.php';"
                >
                    Cancel
                </button>
            </div>
        </form>
    <?php endif; ?>

    <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>