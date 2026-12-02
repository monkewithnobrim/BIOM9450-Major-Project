<?php
//this loads and executes the auth.php file 
//which is responsible for all the authentication related funcitons

//require_once loads and executes another PHP file once per request
//_DIR_ returns the absolute directory pth of the current PHP file
//. joins two strongs together
require_once __DIR__ . '/auth.php';

//load database connection for saving patient records
// establishes a connection b/w PHP and the MySQL database
require_once __DIR__ . '/db.php';
//loads validation functions 
require_once __DIR__ . '/validation.php';

//patient list setup: start with no records and no error message
$patients = []; //creates an empty array that will later store all patient records retrieved from the database
$statement = null; //creates a variable that will later store a prepared SQL statement
$errorMessage = ''; //creates an empty string that will later store an error message if something goes wrong

//SEARCH INPUT: read the submitted search text and remove surrounding spaces
//retrieves the search text entered by the practitioner and stores it in $searchValue
//$searchValueis is the variable storing the original search input
//['search'] key used to retrieve the submitted search text
//?? Null coalescing operator
// '' an empty string used if the search value is missing or null
$searchValue = $_GET['search'] ?? '';
//checks whether the submitted search value is a string
//if it is, the code cleans it; otherwise, it assigns an empty string
$search = is_string($searchValue) ? clean($searchValue) : '';

//SEARCH VALIDATION: reject incorrectly structured or overly long search values
//checks whether the submitted search input is invalid
//two conditions 1.is the original input not a string 2.is the search text too long
if (!is_string($searchValue) || mb_strlen($search, 'UTF-8') > 100) {
    //assigns an error message to the $errorMessage variable if either validation condition is true
    $errorMessage = 'Enter search text containing no more than 100 characters.';
}

//html output: escape database values before displaying them on the page
//first define the shared function
function escapeHtml(string $value): string
{
    //uses PHP's built-in htmlspecialchars() function to convert special characters into HTML entities
    //return sends the converted string back to wherever the function was called
    return htmlspecialchars( 
        $value, //passes the string received by escapeHtml() into the htmlspecialchars() function
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

//patient retrieval: run the query when the search input is valid
//if $errorMessage is empty, no validation errors have been detected
//so the code can proceed to retrieve patient records
//If $errorMessage contains an error, the entire database retrieval block is skipped
if ($errorMessage === '') {
    //attempts to execute the instructions inside the block
    try {
        //browse query: retrieve all patients when the search is empty
        if ($search === '') {
            //creates an SQL query and stores it as a string in the $sql variable
            //the SELECT statement specifies which columns to retrieve from the database
            // FROM specifies which database table the information should be retrieved from
            //patient photo data: retrieve each patient's stored photo path with their details
            $sql = 'SELECT patient_id, first_name, last_name,
                    date_of_birth, gender, room, admission_date, photo_path
                    FROM patient
                    ORDER BY last_name, first_name, patient_id';

            $result = $conn->query($sql); //executes the SQL query and stores the returned result in $result

            //If the search field is not empty the code executes 
            //the specific patient search query instead of retrieving all patients
        } else {
            //search query: match names or rooms containing the search text
            //patient IDs must match the complete search value
            //WHERE	filters database records according to a condition
            //LOCATE() searches for a substring within another string
            //?	is a placeholder for the submitted search text
            //first_name is the database column being searched
            //> 0 checks whether the search text was found
            //The OR operator means that the patient can match either 
            //the first name condition or the other condition
            $sql = 'SELECT patient_id, first_name, last_name,
                    date_of_birth, gender, room, admission_date, photo_path
                    FROM patient
                    WHERE LOCATE(?, first_name) > 0
                       OR LOCATE(?, last_name) > 0
                       OR LOCATE(?, CONCAT(first_name, " ", last_name)) > 0
                       OR LOCATE(?, room) > 0
                       OR CAST(patient_id AS CHAR) = ?
                    ORDER BY last_name, first_name, patient_id';

            //prepared statement: supply search values separately from the SQL
            $statement = $conn->prepare($sql);
            //associates the submitted search value with each of the five placeholders in the SQL query
            // the 'sssss' indicates that the corresponding parameter is a string
            $statement->bind_param(
                'sssss',
                $search,
                $search,
                $search,
                $search,
                $search
            );

            //executes the prepared SQL query using the bound search values
            $statement->execute();
            //retrieves the result set produced by the executed prepared statement and stores it in $result
            $result = $statement->get_result();
        }

        //patient list: copy each matching database row into the array
        //creates a loop that retrieves one patient record at a time from the database query result
        //fetch_assoc() retrieves one row from the database result and converts it into an associative array, 
        //using the database column names as the array keys
        while ($patient = $result->fetch_assoc()) {
            $patients[] = $patient; //this adds the pateints to the array
        }

        //query cleanup: release the result after reading the records
        //release the original query result because we have already copied the information we need
        $result->free();

        if ($statement instanceof mysqli_stmt) {
            $statement->close();
        }

    //Catches database exceptions that occur within the preceding try block
    } catch (mysqli_sql_exception $error) {
        //error handling: log the technical details and prepare user feedback
        //$error->getMessage() retrieves the specific reason why the database operation failed
        error_log('Patient search failed: ' . $error->getMessage());
        $errorMessage = 'The patient list could not be loaded. Please try again.';
    }
}

?>

<!-- Task 2: This is the webpage for practitioners to browse, search and edit patient records-->
<!--Tells the browser that the document uses HTML5-->
<!doctype html>
<html lang="en"> <!--specify the documents language to be english-->
<head> <!--Begins the section containing information and configuration about the 
    webpage. contains information such as the browser tab title, stylesheet and character encoding. 
    It does not contain the main visible webpage content.-->

    <!--support text characters used in patient names-->
    <meta charset="utf-8">

    <!--make the page fit different screen widths-->
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!--set the browser tab title-->
    <title>Patient records</title>
    <!--Connects the HTML webpage to the external CSS stylesheet.-->
    <link rel="stylesheet" href="style.css">
</head> <!--Marks the end of the webpage's configuration section-->

<!--Begins the section containing the visible webpage content-->
<!--Class = Assigns a CSS class to an HTML element-->
<body class="patient-list-page">

    <!--includes the shared header from the shared header.php file-->
    <!-- <php opens a PHP block--> 
    <!--require Loads and executes another PHP file-->
    <!--__DIR__	Directory containing the current PHP file-->
    <!--.	Concatenation operator-->
    <!--'/header.php'	File being included-->
    <?php require __DIR__ . '/header.php'; ?>
    
    <!-- main page heading-->
    <h1>Patient records</h1>

    <?php if ($errorMessage !== ''): ?> <!--checks whether $errorMessage is not an empty string-->
        <!--query feedback: display an error if the records could not be read-->
        <p role="alert"> <!--creates a paragraph containing the error message-->
            <!--Displays the error message while converting special HTML characters into safe HTML entities-->
            <?= htmlspecialchars(
                $errorMessage,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            ) ?>
        </p>
    <?php else: ?>

        <!--temporary check: show how many patient records were retrieved-->
        <p>Patient records loaded: <?= count($patients) ?></p>
    <?php endif; ?>

    <!--SEARCH PATIENT section: collect a name, patient ID or room to search for-->
    <section aria-labelledby="patient-search-heading">
        <!--creates a second-level heading displaying Search patients-->
        <!--the id connects this heading to the aria-labelledby attribute from the previous line-->
        <h2 id="patient-search-heading">Search patients</h2>

        <!--search form: send the search text to this page using GET-->
        <!--Creates the HTML form used to submit search information-->
        <!--action="patient_search.php" specifies which PHP page receives the submitted information-->
        <form action="patient_search.php" method="get" class="patient-search-form">
            <p>
                <!--displays a label explaining what information the practitioner can enter-->
                <label for="search">Patient name, ID or room</label>
                <!--creates the input field where practitioners enter their search text-->
                <!--the value line automatically fills the search input field with the previously submitted search text-->
                <input
                    type="search"
                    id="search"
                    name="search"
                    maxlength="100"
                    placeholder="For example, Margaret, 1 or A01"
                    value="<?= escapeHtml($search) ?>"
                >
            </p>

            <!--search controls: submit the search or clear it and reload all patients-->
            <!--Creates a container grouping the Search and Clear Search buttons-->
            <!--The form-actions class allows CSS to control their positioning, alignment and spacing-->
            <div class="form-actions"> 
                <button type="submit">Search</button> <!--Creates a button that submits the search form when clicked-->
                <button class="secondary"
                    type="button"
                    onclick="window.location.href='patient_search.php';"
                >
                    Clear search
                </button>
            </div>
        </form>
    </section>

    <!--LIST PATIENT section: display the records retrieved from Nathan's database-->
    <section aria-labelledby="patient-list-heading">
        <h2 id="patient-list-heading">Patient list</h2>

        <!--checks whether the $errorMessage variable contains an empty string-->
        <!--if $errorMessage is empty, no error has been recorded and the code can continue displaying the patient list-->
        <?php if ($errorMessage === ''): ?>
            <!--Checks whether the $patients array is empty-->
            <?php if ($patients === []): ?>
                <!--empty results: distinguish an unsuccessful search from an empty database-->
                <!--Checks whether the $search variable is not an empty string-->
                <?php if ($search !== ''): ?>
                    <p>No patients match your search</p>
                <?php else: ?>
                    <p>No patients have been added yet</p>
                <?php endif; ?>
            
            <!--Otherwise, patients were retrieved-->
            <?php else: ?>
                <!--patient table: display one row for each patient-->
                <!--Creates a container around the patient table.-->
                <div class="table-scroll">
            <table>
                    <caption>Patients listed alphabetically by last name</caption>

                    <!--table headings: identify the information in each column-->
                    <thead> <!--Creates the header section of the HTML table-->
                        <tr> <!--This creates a horizontal row that will contain all nine column headings-->
                            <th scope="col">Patient ID</th> <!--Creates the heading for the Patient ID column-->
                            <th scope="col">First name</th> <!--scope="col"	specifies that the heading describes a column-->
                            <th scope="col">Last name</th>
                            <th scope="col">Date of birth</th>
                            <th scope="col">Gender</th>
                            <th scope="col">Room</th>
                            <th scope="col">Admission date</th>
                            <!--patient photo column: identify the image displayed for each patient-->
                            <th scope="col">Photo</th>
                            <!--provide access to editing a patient-->
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>

                    <!--table body: repeat the row below for every patient-->
                    <tbody> <!--Creates the section of the table that contains the actual patient records-->
                        <?php foreach ($patients as $patient): ?> <!--It loops through the $patients array, allowing the code to display each patient individually-->
                            <tr>
                                <td><?= escapeHtml((string) $patient['patient_id']) ?></td>
                                <td><?= escapeHtml($patient['first_name']) ?></td>
                                <td><?= escapeHtml($patient['last_name']) ?></td>
                                <td><?= escapeHtml($patient['date_of_birth']) ?></td>
                                <td><?= escapeHtml($patient['gender']) ?></td>
                                <td><?= escapeHtml($patient['room']) ?></td>
                                <td><?= escapeHtml($patient['admission_date']) ?></td>

                                <!--edit action: send the selected patient's ID to the edit page-->
                                <!--patient photo: check that the stored path points to an existing local image-->
                                <td> <!--Creates a table data cell for the current patient's photograph-->
                                    <!--Switches from HTML to PHP so that the server can retrieve and validate the patient's photo-->
                                    <?php 
                                    //photo path: read the database value and locate the actual file
                                    $photoPath = $patient['photo_path'] ?? '';
                                    //locate the actual image file
                                    $photoFile = $photoPath !== '' //Checks whether $photoPath is not an empty string
                                        ? realpath(__DIR__ . '/' . $photoPath) //If the condition is true constructs the file path
                                        : false;

                                    //allowed folders:creates an array containing the absolute path of the authorised photo directory
                                    $photoFolders = [
                                        realpath(__DIR__ . '/photos'),
                                    ];

                                    //VALIDATE THE PATIENT PHOTO: file validation: accept existing image files directly inside an allowed folder
                                    $photoAvailable = $photoFile !== false //Checks whether $photoFile is not the Boolean value false
                                        && is_file($photoFile) //checks if it is an actual file
                                        //checks whether the directory containing the photo is included in the authorised folder array
                                        && in_array(dirname($photoFile), $photoFolders, true)
                                        //checks whether the file extension is one of the permitted image extensions
                                        && in_array(
                                            strtolower(pathinfo($photoFile, PATHINFO_EXTENSION)),
                                            ['jpg', 'jpeg', 'png'],
                                            true
                                        );
                                    ?>
                                    <!--checks whether $photoAvailable is true-->
                                    <!--specifies the location from which the browser should load the image-->
                                    <!-- loading="lazy" allows the browser to defer loading images until they are near the visible portion of the webpage-->
                                    <?php if ($photoAvailable): ?>
                                        <img
                                            src="<?= escapeHtml($photoPath) ?>"
                                            alt="<?= escapeHtml(
                                                'Photo of ' . $patient['first_name'] . ' ' . $patient['last_name']
                                            ) ?>"
                                            width="80"
                                            loading="lazy"
                                        >
                                    <?php else: ?>
                                        <!--missing photo feedback: cover empty paths and unavailable image files-->
                                        <span>No photo available</span>
                                    <?php endif; ?>
                                </td>
                                <!--Creates a clickable hyperlink that directs the practitioner to the Edit Patient webpage for the selected patient-->
                                <td>
                                    <a class="button secondary small-button" href="patient_edit.php?patient_id=<?= (int) $patient['patient_id'] ?>">
                                        Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
</div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    
    <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>