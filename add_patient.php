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

//retrieves the confirmation message after a patient -->
//has been successfully added and ensures that the message is only displayed once
//$successMessage is a variable used to store the confirmation message
//Built-in PHP array that stores information across requests
//Key used to retrieve a specific value from the session
// ?? null coalescing operator checks whether the value on its left exists and is not null -->
// if it exists, use that value. Otherwise, use the value on the right which is empty string
$successMessage = $_SESSION['patient_success'] ?? '';
//this remove the stored success message
//unset() is a built-in PHP language construct that removes a variable or an array entry
// Here it removes the patient_success entry from the session -->
// since the confirmation message should only appear once after successfully adding a patient
unset($_SESSION['patient_success']);

// start with empty values when the page first opens
// initialise the six patient fields
//'first_name' = Key used to identify the stored value
//=> = associates the key with its corresponding value
//" initial value set to empty string
$fields = [
    'first_name' => '',
    'last_name' => '',
    'date_of_birth' => '',
    'gender' => '',
    'room' => '',
    'admission_date' => '',
];

//DETECT FORM SUBMISSION AND COLLECT PATIENT INFO
// track whether the practitioner submitted the form
// $formSubmitted is a variable storing whether the form was submitted
//['REQUEST_METHOD'] Retrieves the HTTP method used for the current request
// 'POST' HTTP request method used to submit the patient form
$formSubmitted = $_SERVER['REQUEST_METHOD'] === 'POST'; 

// read all six fields when the form is submitted
// An if statement executes a block of code only when its condition evaluates to true
// array_keys() is a built-in PHP function that extracts all the keys from an array
// A foreach loop executes the same block of code once for every element in an array
if ($formSubmitted) {
    foreach (array_keys($fields) as $name) { //foreach loops through all six patient fields processes each of the six patient fields individually
        $value = $_POST[$name] ?? ''; //this retrieves the information entered by the practitioner for the current field
        //if a field is missing from the submitted data, PHP uses an empty string rather than producing an undefined array key warning

        //accept text and remove spaces from the beginning and end
        //$fields[$name] = stores the cleaned value in the appropriate entry of the $fields associative array
        //is_string() is a built-in PHP function that checks whether a variable contains a string
        //USE OF SHARED FUNCTION clean($value) prepares the value for subsequent validation
        $fields[$name] = is_string($value) ? clean($value) : '';
    }
}

// collect validation messages. This validates all six fields in PHP and will display any errors
// this creates an empty array called $errors (indexed array containing list of error messages)
// initially it contains nothing because no validation has been performed yet
// [] after $errors tell PHP to append a new element to the end of the array
$errors = [];
// initialise patient ID variable and assigns it the value null
$patientID = null;

// escape submitted text before displaying it inside HTML this is a function
//"function" declares a reusable function
//escapehtml is the name of the function
// string $value is where the parameter is declared as a string
//: string declares that the function returns a string
function escapeHtml(string $value): string //$value is the first argument passed into htmlspecialchars() specifies the text that the function needs to convert
{
    return htmlspecialchars( //ENT_QUOTES | ENT_SUBSTITUTE, is the second argument passed into htmlspecialchars()
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8' // This is the third argument passed into htmlspecialchars() is a character encoding standard that represents characters from many different languages
    );
}

//server sided VALIDATION OF PATIENT DETAILS
if ($formSubmitted) { // the if statement ensures that validation only occurs after the practitioner submits the form
    // validate patient details using the shared validation functions
    $birthError = validate_date($fields['date_of_birth'], 'Date of birth');
    $admissionError = validate_date($fields['admission_date'], 'Admission date', true);
    $errors = array_values(array_filter([
        validate_name($fields['first_name'], 'First name'), //Calls the shared validate_name() function to check whether the submitted first name meets the application's naming requirements
        validate_name($fields['last_name'], 'Last name'),
        validate_room($fields['room']), //Calls the custom validate_room() function to check whether the submitted room number follows the required format
        validate_in_list($fields['gender'], ['F', 'M', 'Other'], 'gender'),
        $birthError,
        $admissionError
    ]));
    // check the relationship between the two dates
    // This checks whether the ADMISSION DATE occurs BEFORE the patient's date of birth
    if ($birthError === '' && $admissionError === '' &&
        $fields['admission_date'] < $fields['date_of_birth']) {
        $errors[] = 'Admission date must be on or after the date of birth.'; //if all three previous conditions are true, this line appends an additional error message to the $errors array
    }
}

// VALIDATE THE OPTIONAL PHOTO USING THE SHARED FUNCTION
$photoExtension = null;//this creates a variable to store the file extension of the uploaded photograph
if ($formSubmitted) { // Check whether the form was submitted
    $photo = $_FILES['photo'] ?? null; //Retrieve the uploaded photograph
    $photoValidation = validate_photo($photo); //validate the photograph Calls the custom validate_photo() function from your shared validation.php file.
    if ($photoValidation !== '') { //check whether validation failed
        $errors[] = $photoValidation; //store the photograph error appends the photograph validation error to the existing $errors array
    } elseif ($photo !== null && $photo['error'] === UPLOAD_ERR_OK) { //Check whether a photograph was successfully uploaded
        // check that the file can be decoded as an image and determine its extension
        $image = @getimagesize($photo['tmp_name']); //Read the uploaded image
        if ($image === false || !in_array($image['mime'], ['image/jpeg', 'image/png'], true)) { //Check whether the image is valid and supported
        //This if checks two possible problems with the uploaded photograph. 
        //1. $image === false Checks whether getimagesize() failed to read the image information.
        //2. !in_array($image['mime'], ['image/jpeg', 'image/png'], true) Checks whether the detected image type is not one of the permitted types.
            $errors[] = 'The uploaded file could not be read as an image.'; //Store the image error
        } else {
            $photoExtension = $image['mime'] === 'image/jpeg' ? 'jpg' : 'png';
        }
    }
}

// PERMANENTLY SAVING THE PATIENT PHOTOGRAPH only after the form passes every validation check
if ($formSubmitted && $errors === []) { // if statement checks that all validation checks have passed
    // Use NULL in the database when no photo was selected
    $photoPath = null; // Initialise the photograph path 
    //Creates a variable that will store the relative file path of the photograph in the database 
    //It initially contains null because uploading a photograph is optional.
    $savedPhoto = null; //Initialise the saved photograph variable
    //Creates another variable that will store the full location of the permanently saved photograph

    try { //begin the try block
        // save a photo only when the upload validation accepted one
        if ($photoExtension !== null) { //Check whether a valid photograph was uploaded
            // use the existing photos folder
            $photoDirectory = __DIR__ . '/photos';//Identify the photos folder

            // stop the save if the folder is missing
            if (!is_dir($photoDirectory)) {//Check whether the folder exists
                throw new RuntimeException( //Creates and throws an exception because the photograph cannot be saved into the required folder
                    'The photos folder is missing.'
                );
            }

            // generate a random filename with the validated extension
            $filename = bin2hex(random_bytes(16)) . '.' . $photoExtension;

            // save the relative path in the patient table
            $photoPath = 'photos/' . $filename;

            // build the full destination path for moving the file
            // Constructs the full location where PHP will permanently save the photograph.
            $destination = $photoDirectory . '/' . $filename;

            // move the uploaded file out of PHP's temporary folder
            // This attempts to move the uploaded photograph from PHP's temporary folder 
            // into the application's permanent photos folder
            if (!@move_uploaded_file(
                $_FILES['photo']['tmp_name'],
                $destination
            )) {
                throw new RuntimeException( //Handle a failed photograph save
                // Throws an exception if move_uploaded_file() fails
                // This immediately transfers execution to the catch block, where the error will be handled.
                    'The patient photo could not be saved.'
                );
            }

            // remember the saved file in case the database insert fails
            $savedPhoto = $destination;
        }

        // INSERT THE VALUES INTO EXISITNG PATIENT TABLE
        // $sql	Variable storing the SQL instruction
        // INSERT INTO = SQL command used to add a new record
        // patient= name of the database table
        // (first_name, last_name, ...)	Columns that will receive information
        // VALUES	Specifies the values to insert
        // ?	Placeholder for a value supplied later
        $sql = 'INSERT INTO patient /*create the SQL statement*/
                    (first_name, last_name, date_of_birth, gender,
                     room, photo_path, admission_date)
                VALUES (?, ?, ?, ?, ?, ?, ?)';

        $statement = $conn->prepare($sql); /*Prepare the SQL statement*/

        // supply the seven values separately from the SQL statement
        // The bind_param() method connects each supplied variable to ->
        // its corresponding question mark in the prepared SQL statement
        $statement->bind_param( //Bind the patient information
            'sssssss', //Specify the data types s= string
            //next few lines supply the actual values
            $fields['first_name'],
            $fields['last_name'],
            $fields['date_of_birth'],
            $fields['gender'],
            $fields['room'],
            $photoPath,
            $fields['admission_date']
        );

        // run the insert and get MySQL's automatically generated patient ID
        //Executes the prepared SQL statement using the seven values supplied through bind_param()
        //This is the line that actually inserts the patient record into the database
        $statement->execute();
        $patientID = $conn->insert_id; //Retrieve the newly generated patient ID
        $statement->close(); //Close the prepared statement

    //Catch exceptions, this catches exceptions that occur inside the previous try block
    } catch (mysqli_sql_exception | RuntimeException $error) { //this catches the exceptions that occur in the previous try block
        // remove the uploaded photo if the patient could not be inserted
        if ($savedPhoto !== null && is_file($savedPhoto)) { //This checks whether a photograph was successfully saved and whether that file still exists
            if (!@unlink($savedPhoto)) { //attempts to delete the previously saved photograph and checks whether the deletion failed
                error_log('Could not remove patient photo: ' . $savedPhoto); //this records a failed deletion
            }
        }

        // record the technical error for troubleshooting
        error_log('Patient insert failed: ' . $error->getMessage());

        // display feedback and retain the entered patient details
        $errors[] = 'The patient could not be saved. Please try again.';
    }

    //this section is the success message and page redirection
    // if 1. errors array is completely empty meaning no errors have been recorded.
    // if 2. Checks whether $patientID is no longer null
    // && means AND so both conditions must be true
    if ($errors === [] && $patientID !== null) { //confirms the successful patient registration
        // store a confirmation message for the redirected page
        //works to store a confirmation message inside the PHP session
        $_SESSION['patient_success'] =
            'Patient added successfully. Patient ID: ' . $patientID;

        // open a fresh form after saving to avoid resubmitting on refresh
        //Instructs the browser to navigate to a fresh instance of the Add patient page
        //The header() function sends an HTTP response header from the server to the browser
        //303 is an HTTP status code called See Other.
        //It tells the browser to retrieve another page rather than repeat the original POST request
        header('Location: add_patient.php', true, 303);
        exit;
    }
}

?>

<!--Task 1: Creating the form for entering a new patients details-->
<!--this sets up the webpage-->
<!doctype html> <!--declares the document type, telling the browser that the document uses HTML5-->
<html lang="en"> <!--specify the documents language to be english-->
<head> <!--Begins the section containing information and configuration about the 
    webpage. contains information such as the browser tab title, stylesheet and character encoding. It does not contain the main visible webpage content.-->
    <meta charset="utf-8">

    <!--this is the title shown in the browser tab-->
    <title>Add patient</title>

    <!--Connects the HTML webpage to the external CSS stylesheet.-->
    <link rel="stylesheet" href="style.css">

    <!--configure the viewport, Helps the webpage display correctly on devices with different screen sizes-->
    <!--Specifies that this setting relates to the visible webpage area-->
    <!--content	= Contains the viewport settings-->
    <!--width=device-width = Sets the viewport width to match the device's screen width-->
    <meta name="viewport" content="width=device-width, initial-scale=1">

</head> <!--Marks the end of the webpage's configuration section-->

<!--Begins the section containing the visible webpage content-->
<!--Class = Assigns a CSS class to an HTML element-->
<!--"patient-form-page"	Name of the CSS class assigned to the body-->
<body class="patient-form-page">

    <!--includes the shared header from the shared header.php file-->
    <!-- <php opens a PHP block--> 
    <!--require Loads and executes another PHP file-->
    <!--__DIR__	Directory containing the current PHP file-->
    <!--.	Concatenation operator-->
    <!--'/header.php'	File being included-->
    <?php require __DIR__ . '/header.php'; ?>

    <!--display the webpage heading-->
    <h1>Add patient</h1>

    <!-- Display confirmation after a successful database save -->
    <!-- DISPLAYING SUCCESS AND ERROR MESSAGES-->
    <?php if ($successMessage !== ''): ?> <!--checks whether $successMessage contains something other than an empty string-->
        <p role="status"> <!--creates a paragraph for the success message-->
            <?= escapeHtml($successMessage) ?> <!--displays the success message-->
        </p>

    <?php endif; ?> <!--end of the if statement-->

    <?php if ($errors !== []): ?> <!--checks if the error exists--> 
        <!--$errors !== [] Checks whether an array is not empty-->
        <div role="alert"> <!--creates an error message container, a container that groups all the error messages together-->
            <!--Displays a paragraph informing the practitioner that they need to correct their submitted information-->
            <p>Please correct the following:</p>

            <ul> <!--Create an unordered list-->
                <!--foreach	Loops through the elements of an array-->
                <!--$errors	Array containing all error messages-->
                <!--as assigns the current array element to a variable-->
                <!--$error variable containing the current individual error-->
                <!-- : begins the loop using alternative PHP syntax-->
                <?php foreach ($errors as $error): ?> <!--Loop through all the errors-->
                    <li> <!--Creates a list item inside the unordered list-->
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        ) ?>
                    </li> 
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <!--CREATE THE PATIENT FORM AND NAME INPUT FIELDS-->

    <!--Creates a form that collects information from the practitioner and sends it to the server when submitted-->
    <!-- <form>	creates an HTML form -->
    <!-- class="patient-form" assigns a class to the form to allow CSS to style the form-->
    <!--method="post" sends the submitted information using an HTTP POST request-->
    <!--enctype="multipart/form-data" specifies an encoding format that supports both text and file uploads-->
    <form class="patient-form" method="post" enctype="multipart/form-data">

        <!--FIRST NAME INPUT: name must meet requirements of maximum 40 characters -->
        <!--value redisplays the submitted first name after a validation error-->
        <p>
            <!--displays the text identifying what the practitioner should enter-->
            <!--for="first_name" = connects the label to an input with the matching ID-->
            <label for="first_name">First name</label> <!--creates the first name label-->
            <input
                type="text"
                id="first_name"
                name="first_name"
                maxlength="40"
                value="<?= escapeHtml($fields['first_name']) ?>"
                required
            >
        </p>

        <!--LAST NAME INPUT: name must meet requirements of maximum 40 characters-->
        <!--value redisplays the submitted last name after a validation error-->
        <p>
            <label for="last_name">Last name</label>
            <input
                type="text"
                id="last_name"
                name="last_name"
                maxlength="40"
                value="<?= escapeHtml($fields['last_name']) ?>"
                required
            >
        </p>

        <!--DATE OF BIRTH INPUT: required date field -->
        <!--value redisplays the submitted date of birth-->
        <p>
            <!--Displays the label "Date of birth" and connects it to the input field with the matching id="date_of_birth"-->
            <label for="date_of_birth">Date of birth</label> 
            <!--creates the input field designed for entering dates-->
            <input
                type="date"
                id="date_of_birth"
                name="date_of_birth"
                value="<?= escapeHtml($fields['date_of_birth']) ?>"
                required
            >
        </p>

        <!-- GENDER INPUT: submit one of the values database table accepts -->
        <!--selected keeps the submitted gender chosen in the dropdown-->
        <p>
            <!--displays the text "Gender" and connects the label to the dropdown menu with the matching ID-->
            <label for="gender">Gender</label> 
            <!--creates a dropdown menu that allows the practitioner to select one of several predefined options-->
            <!--<select> creates a dropdown menu-->
            <select id="gender" name="gender" required>
                <!--creates a default option-->
                <!--Creates the initial option displayed when the practitioner first opens the form-->
                <!--value="" assigns an empty string as its submitted value-->
                <option value="">Select gender</option>
                <!--creates the female option,creates a dropdown option whose submitted value is F-->
                <option value="F"
                    <?= $fields['gender'] === 'F' ? 'selected' : '' ?>>
                    Female
                </option> <!--Retain the previously selected gender-->

                <option value="M"
                    <?= $fields['gender'] === 'M' ? 'selected' : '' ?>>
                    Male
                </option>

                <option value="Other"
                    <?= $fields['gender'] === 'Other' ? 'selected' : '' ?>> 
                    Other
                </option>

            </select> <!--close the dropdown-->
        </p>

        <!-- ROOM INPUT SECTION: required text field, maximum 10 characters.for example, text allows room values such as 12A-->
        <!--value redisplays the submitted room-->
        <p>
            <label for="room">Room</label> <!--creates the room label-->
            <!--creates a text input for the room-->
            <input
                type="text"
                id="room"
                name="room"
                maxlength="10"
                value="<?= escapeHtml($fields['room']) ?>"
                required
            >
        </p>

        <!--ADMISSION DATE INPUT: required date field-->
        <!--value redisplays the submitted admission date-->
        <p>
            <label for="admission_date">Admission date</label>
            <!--the type=date creates an input field that provides a calendar picker for selecting a date-->
            <input
                type="date"
                id="admission_date"
                name="admission_date"
                value="<?= escapeHtml($fields['admission_date']) ?>"
                required
            >
        </p>

        <!--OPTIONAL PHOTO INPUT: optional file picker for JPEG or PNG images -->
        <!--browsers require the user to select the photo again after submission-->
        <p>
            <!--creates the photograph label-->
            <label for="photo">Patient photo (optional)</label>
            <!--creates an input field that allows the practitioner to select a file from their computer-->
            <input
                type="file"
                id="photo"
                name="photo"
                accept="image/jpeg,image/png"
                aria-describedby="photo_hint"
            >
            <small id="photo_hint">
                <!--checks whether the $errors array contains any error messages-->
                <!--If the errors array is not empty, the following reminder message is displayed-->
                <!--this message will appear when tring to submit incorrect info in other fields, 
                since photo cant be retained this small message will pop up-->
                <?php if ($errors !== []): ?> 
                    If you need to correct an error, select your photo again.
                <?php endif; ?>
            </small>
        </p>

        <!--submit all the fields above-->
        <div class="form-actions">
            <!--creates the clickable submit button-->
            <button type="submit">Add patient</button>
        </div>
    </form>
    
    <!--include the shared footer from footer.php-->
    <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>