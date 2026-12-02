<?php
//this loads and executes the auth.php file 
//which is responsible for all the authentication related funcitons

//require_once loads and executes another PHP file once per request
//_DIR_ returns the absolute directory pth of the current PHP file
//. joins two strongs together
require_once __DIR__ . '/auth.php';

// timezone setup: use Sydney local time
date_default_timezone_set('Australia/Sydney');

//load database connection for saving patient records
// establishes a connection b/w PHP and the MySQL database
require_once __DIR__ . '/db.php';
//loads validation functions 
require_once __DIR__ . '/validation.php';

// report setup: initialise variables
$patients = [];
$reportRows = [];
$groupedRecords = [];
$errorMessage = '';
$reportError = '';

// filter setup: capture the selected patient and reporting period
$patientInput = $_GET['patient_id'] ?? ''; //Retrieves the patient ID from the URL and stores it in $patientInput
$periodInput = $_GET['report_period'] ?? ''; //Retrieve the selected reporting period
$selectedPatient = is_string($patientInput) ? clean($patientInput) : ''; //Check and clean the patient input
$selectedPeriod = is_string($periodInput) ? clean($periodInput) : ''; //Check and clean the reporting period
if (!is_string($patientInput) || !is_string($periodInput)) { //Check for invalid input data types
    $reportError = 'Please select valid report criteria.';
}
$startDate = '';
$endDate = '';

// html output: safely escape values before displaying them
//Defines a reusable function called escapeHtml()
function escapeHtml(string $value): string
{
    //Uses PHP's built-in htmlspecialchars() function to convert special HTML characters into safe HTML entities
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// date display: convert database dates into readable dates
function formatReportDate(string $date): string
{
    return date('d/m/Y', strtotime($date));
}

//PATIENT RETRIVAL: retrieve all patients for the selection dropdown
//Begins a TRY block of code that PHP will attempt to execute
try {
    //define the SQL query
    //select the required columns
    //specify the database table
    $sql = 'SELECT patient_id, first_name, last_name
            FROM patient
            ORDER BY last_name, first_name';

    $result = $conn->query($sql); //Execute the SQL query

    // retrieve one patient at a time as an associative array
    // continue until there are no more records
    while ($patient = $result->fetch_assoc()) {
        $patients[] = $patient;
    }

    $result->free();
//catch any MySQLi exception thrown inside the try block
} catch (mysqli_sql_exception $error) {
    // error handling: log the technical error and prepare user feedback
    error_log('Patient retrieval failed: ' . $error->getMessage());
    $errorMessage = 'The patient list could not be loaded. Please try again.';
}

// patient validation: check that the selected patient exists
if ($selectedPatient !== '') { //Checks whether $selectedPatient is not an empty string
    if (!ctype_digit((string) $selectedPatient)) { //checks whether the selected patient ID contains anything other than numerical digits
        $reportError = 'Please select a valid patient.';
    } else { //otherwise, continue validation
        $patientExists = false;

        //Loop through all retrieved patients
        foreach ($patients as $patient) {
            //Checks whether the current patient's ID matches the selected patient ID
            if ((string) $patient['patient_id'] === (string) $selectedPatient) {
                $patientExists = true; //Confirm that the patient exists
                break; //Stop searching
            }
        }

        if (!$patientExists) { //Check whether no matching patient was found
            $reportError = 'The selected patient could not be found.';
        }
    }
}

// reporting period calculation: calculate the previous and upcoming weeks
if ($selectedPeriod !== '') { //Checks whether $selectedPeriod is not an empty string
    if (($periodError = validate_in_list($selectedPeriod, ['previous_week', 'upcoming_week'], 'reporting period')) !== '') {
        $reportError = $periodError;
    } else { //Continue if the reporting period is valid

        // upcoming week: the demonstration data is fixed to start on Monday 30 November 2026
        $upcomingStart = new DateTime('2026-11-30');

        // previous week: calculate the Monday and Sunday before the upcoming week
        //Creates a separate copy of the $upcomingStart DateTime object and assigns it to $previousStart
        $previousStart = clone $upcomingStart; 
        $previousStart->modify('-7 days'); //Calculate the previous week's Monday

        $previousEnd = clone $upcomingStart;
        $previousEnd->modify('-1 day'); //Calculate the previous week's Sunday

        // upcoming week: calculate the Sunday after the upcoming Monday
        $upcomingEnd = clone $upcomingStart;
        $upcomingEnd->modify('+6 days'); //Calculate the upcoming week's Sunday

        // report dates: assign the dates for the selected period
        if ($selectedPeriod === 'previous_week') { //Check whether Previous Week was selected
            $startDate = $previousStart->format('Y-m-d'); //Assign the starting date
            $endDate = $previousEnd->format('Y-m-d'); //Assign the ending date
        } else { //Otherwise, use the upcoming week
            $startDate = $upcomingStart->format('Y-m-d');
            $endDate = $upcomingEnd->format('Y-m-d');
        }
    }
}

// medication report retrieval: retrieve records for the selected reporting period
//Checks three conditions before attempting to retrieve medication records
// $selectedPeriod !== '' reporting period has been selected
//$reportError === '' there are no report validation errors
//$errorMessage === '' there are no patient retrieval errors
if ($selectedPeriod !== '' && $reportError === '' && $errorMessage === '') {
    try {
        // medication query: join the five database tables to retrieve report details
        //SELECT tells MySQL which columns should be retrieved
        //Retrieves the practitioner's full name from the practitioner table and assigns it the column alias practitioner_name
        $sql = 'SELECT
                    a.admin_id,
                    a.scheduled_date,
                    a.status,
                    a.practitioner_id,
                    a.administered_at,
                    a.notes,
                    p.patient_id,
                    p.first_name,
                    p.last_name,
                    p.room,
                    m.name AS medication_name,
                    m.strength,
                    m.form,
                    m.route,
                    o.dose,
                    o.round,
                    pr.full_name AS practitioner_name
                FROM medication_administration a
                INNER JOIN medication_order o ON a.order_id = o.order_id
                INNER JOIN patient p ON o.patient_id = p.patient_id
                INNER JOIN medication m ON o.medication_id = m.medication_id
                LEFT JOIN practitioner pr ON a.practitioner_id = pr.practitioner_id
                WHERE a.scheduled_date BETWEEN ? AND ?'; //Restrict the reporting period

        // patient filter: restrict the report when one patient is selected
        if ($selectedPatient !== '') { //Check whether a specific patient is selected
            $sql .= ' AND p.patient_id = ?';
        }

        // report sorting: organise records by practitioner, patient and date
        //Adds the ORDER BY clause to the existing SQL query
        // COALESCE(pr.full_name, "Practitioner not assigned"), Sort by practitioner name
        $sql .= ' ORDER BY
                    COALESCE(pr.full_name, "Practitioner not assigned"),
                    p.last_name,
                    p.first_name,
                    a.scheduled_date,
                    FIELD(o.round, "morning", "afternoon", "evening")';

        //prepare the SQL query containing the question mark placeholders
        $stmt = $conn->prepare($sql);

        //check whether an individual patient has been selected
        if ($selectedPatient !== '') {
            //convert the selected patient ID from a string to an integer
            $patientId = (int) $selectedPatient;

            // Bind three parameters to the SQL placeholders
            // s = string: starting date
            // s = string: ending date
            // i = integer: patient ID
            $stmt->bind_param('ssi', $startDate, $endDate, $patientId);
        } else {
            $stmt->bind_param('ss', $startDate, $endDate);
        }
        //execute the prepared SQL statement using the bound values
        $stmt->execute();
        //retrieve the database result containing matching medication records
        $result = $stmt->get_result();

        // Retrieve each medication record as an associative array
        while ($record = $result->fetch_assoc()) {
            $reportRows[] = $record;
        }

        $result->free();
        $stmt->close();

        // Loop through every medication record stored in the array
        foreach ($reportRows as $record) {
            //retrieve the practitioner name
            $practitionerGroup = $record['practitioner_name'] ?? 'Practitioner not assigned';
            //append the medication record to its practitioner group
            $groupedRecords[$practitionerGroup][] = $record;
        }
    //catch any MySQLi exceptions thrown inside the try block
    } catch (mysqli_sql_exception $error) {
        // error handling: log the technical error and prepare user feedback
        error_log('Medication report retrieval failed: ' . $error->getMessage());
        $reportError = 'The medication report could not be generated. Please try again.';
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <!-- page setup: define the webpage title and character encoding -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medication Report</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="report-page">
    <?php require __DIR__ . '/header.php'; ?>
    <!-- CARECODE PAGE STYLING -->

    <!-- report heading: identify the purpose of the webpage -->
    <h1>Medication Report</h1>

    <!-- report filter section: allow users to select patients and reporting periods -->
    <?php if ($errorMessage !== ''): ?>
        <p role="alert"><?php echo escapeHtml($errorMessage); ?></p>
    <?php else: ?>
        <!--display the report form if there are no patient retrieval errors-->
        <!--GET submits the selected values through the URL-->
        <!--action specifies the PHP page that receives the submitted values-->
        <form method="GET" action="medication_report.php" class="filter-bar">
            <!-- patient selection: allow users to select all patients or one patient -->
            <div>
                <label for="patient_id">Patient:</label> <!--associate the Patient label with the patient_id dropdown-->
                <!--create a dropdown that submits its value as patient_id-->
                <select name="patient_id" id="patient_id">
                    <!--an empty value represents all patients-->
                    <option value="">All Patients</option> 

                    <!--loop through every patient retrieved from the database-->
                    <?php foreach ($patients as $patient): ?>
                        <!--use the patient id as the submitted option value-->
                        <!--convert the id to a string before escaping it-->
                        <!--retain the selected option after form submission-->
                        <option
                            value="<?php echo escapeHtml((string) $patient['patient_id']); ?>"
                            <?php echo (string) $selectedPatient === (string) $patient['patient_id'] ? 'selected' : ''; ?>
                        >
                            <?php echo escapeHtml($patient['first_name'] . ' ' . $patient['last_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
    
            </div>

            <!-- reporting period selection: allow users to select the previous or upcoming week -->
            <div>
                <label for="report_period">Reporting Period:</label> <!--associate the label with the reporting period dropdown-->
                
                <!--create a dropdown that submits its value as report_period-->
                <!--required prevents normal form submission without a selected period-->
                <select name="report_period" id="report_period" required>
                    <option value="">Select Reporting Period</option>

                    <!--submit previous_week when this option is selected-->
                    <!--retain the selection if previous_week was previously submitted-->
                    <option value="previous_week" <?php echo $selectedPeriod === 'previous_week' ? 'selected' : ''; ?>>
                        Previous Week
                    </option>

                    <!--submit previous_week when this option is selected-->
                    <!--retain the selection if previous_week was previously submitted-->
                    <option value="upcoming_week" <?php echo $selectedPeriod === 'upcoming_week' ? 'selected' : ''; ?>>
                        Upcoming Week
                    </option>
                </select>
    
            </div>
            <button type="submit">Generate Report</button> <!--submit the selected patient and reporting period to the php page-->
        </form>
    <?php endif; ?>

    <!-- report error section: display errors encountered while generating the report -->
    <?php if ($reportError !== ''): ?>
        <p role="alert"><?php echo escapeHtml($reportError); ?></p>
    <?php endif; ?>

    <!-- report results section: display the selected criteria and medication records -->
    <?php if ($startDate !== '' && $endDate !== '' && $reportError === '' && $errorMessage === ''): ?>
        <hr>

        <!-- report summary: display the selected patient and reporting period -->
        <h2>
            <?php echo $selectedPeriod === 'previous_week' ? 'Previous Week Medication Report' : 'Upcoming Week Medication Report'; ?>
        </h2>

        <p>
            <strong>Patient:</strong>
            <?php
            if ($selectedPatient === '') {
                echo 'All Patients';
            } else {
                foreach ($patients as $patient) {
                    if ((string) $patient['patient_id'] === (string) $selectedPatient) {
                        echo escapeHtml($patient['first_name'] . ' ' . $patient['last_name']);
                        break;
                    }
                }
            }
            ?>
        </p>

        <p>
            <strong>Reporting Period:</strong>
            <?php echo escapeHtml(formatReportDate($startDate)); ?>
            to
            <?php echo escapeHtml(formatReportDate($endDate)); ?>
        </p>

        <p><strong>Total Medication Records:</strong> <?php echo count($reportRows); ?></p>

        <!-- previous week report: display actual medication administration outcomes -->
        <?php if ($selectedPeriod === 'previous_week'): ?>

            <!--display the heading for the historical medication report-->
            <h2>Medication Administration History</h2>
            <!--describe the purpose of the previous week report-->
            <p>This report displays medication administration records and their recorded outcomes for the selected period</p>

            <?php if (empty($groupedRecords)): ?>
                <!--inform the practitioner if no matching records were found-->
                <p>No medication administration records were found for this period</p>
            <?php else: ?>
                <!-- practitioner grouping: display medication records under each practitioner -->
                <!--loop through each practitioner group-->
                <!--practitionername stores the associative array key-->
                <!--records stores all medication records belonging to that practitioner-->
                <?php foreach ($groupedRecords as $practitionerName => $records): ?>
                    <h3>Practitioner: <?php echo escapeHtml($practitionerName); ?></h3>

                    <div class="table-scroll">
<table>
                        <thead>
                            <tr>
                                <th>Patient ID</th>
                                <th>Patient Name</th>
                                <th>Room</th>
                                <th>Medication</th>
                                <th>Strength</th>
                                <th>Dose</th>
                                <th>Round</th>
                                <th>Route</th>
                                <th>Scheduled Date</th>
                                <th>Outcome</th>
                                <th>Administered At</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!--loop through every medication record belonging to the current practitioner-->
                            <?php foreach ($records as $record): ?>
                                <tr>
                                    <td><?php echo escapeHtml((string) $record['patient_id']); ?></td>
                                    <td><?php echo escapeHtml($record['first_name'] . ' ' . $record['last_name']); ?></td>
                                    <td><?php echo escapeHtml($record['room']); ?></td>
                                    <td><?php echo escapeHtml($record['medication_name']); ?></td>
                                    <td><?php echo escapeHtml($record['strength']); ?></td>
                                    <td><?php echo escapeHtml($record['dose']); ?></td>
                                    <td><?php echo escapeHtml(ucfirst($record['round'])); ?></td>
                                    <td><?php echo escapeHtml(ucfirst($record['route'])); ?></td>
                                    <td><?php echo escapeHtml(formatReportDate($record['scheduled_date'])); ?></td>
                                    <td><span class="status <?= escapeHtml(str_replace(' ', '-', $record['status'])) ?>"><?php echo escapeHtml(ucwords($record['status'])); ?></span></td>
                                    <td><?php echo $record['administered_at'] !== null ? escapeHtml($record['administered_at']) : 'Not recorded'; ?></td>
                                    <td><?php echo $record['notes'] !== null ? escapeHtml($record['notes']) : '-'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
</div>
                    <br>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>

        <!-- upcoming week report: display future medication schedules -->
        <?php if ($selectedPeriod === 'upcoming_week'): ?>
            <h2>Upcoming Medication Schedule</h2>
            <p>This report displays scheduled medication doses for the upcoming week</p>

            <?php if (empty($groupedRecords)): ?>
                <p>No upcoming medication schedules were found for this period</p>
            <?php else: ?>
                <!-- practitioner grouping: organise future schedules by assigned practitioner -->
                <?php foreach ($groupedRecords as $practitionerName => $records): ?>
                    <h3>Practitioner: <?php echo escapeHtml($practitionerName); ?></h3>

                    <div class="table-scroll">
<table>
                        <thead>
                            <tr>
                                <th>Patient ID</th>
                                <th>Patient Name</th>
                                <th>Room</th>
                                <th>Medication</th>
                                <th>Strength</th>
                                <th>Dose</th>
                                <th>Round</th>
                                <th>Route</th>
                                <th>Scheduled Date</th>
                                <th>Status</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($records as $record): ?>
                                <tr>
                                    <td><?php echo escapeHtml((string) $record['patient_id']); ?></td>
                                    <td><?php echo escapeHtml($record['first_name'] . ' ' . $record['last_name']); ?></td>
                                    <td><?php echo escapeHtml($record['room']); ?></td>
                                    <td><?php echo escapeHtml($record['medication_name']); ?></td>
                                    <td><?php echo escapeHtml($record['strength']); ?></td>
                                    <td><?php echo escapeHtml($record['dose']); ?></td>
                                    <td><?php echo escapeHtml(ucfirst($record['round'])); ?></td>
                                    <td><?php echo escapeHtml(ucfirst($record['route'])); ?></td>
                                    <td><?php echo escapeHtml(formatReportDate($record['scheduled_date'])); ?></td>
                                    <td><span class="status <?= escapeHtml(str_replace(' ', '-', $record['status'])) ?>"><?php echo escapeHtml(ucwords($record['status'])); ?></span></td>
                                    <td><?php echo $record['notes'] !== null ? escapeHtml($record['notes']) : '-'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
</div>
                    <br>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>


    <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>