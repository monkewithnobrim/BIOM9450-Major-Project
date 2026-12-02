<?php
// dispensing.php: provides an interface for practitioners to review and record medication
// retrieves the information provided by the user and validates
// using the valid parameters to query the sever for the information (patients and their medications) to be displayed
// allowing pending medications to be administered and record outcomes using dispense_save.php -- get the information for the form

// loads the auth functionality to ensure the user is logged in
require_once __DIR__ . '/auth.php';
// connecting to the medication db
require_once __DIR__ . '/db.php';
// loads validation functions
require_once __DIR__ . '/validation.php';

// establishing permitted values
// array containing the available medication round options
$rounds = ['all', 'morning', 'afternoon', 'evening'];
// array containing the valid medication administration outcomes
$statuses = ['given', 'refused', 'fasting', 'no stock', 'ceased'];
// gets the selected date from the url
// defaults to the current date if no valid string is provided
$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : date('Y-m-d');
// gets the selected medication round from the url
// defaults to all rounds if no valid string is provided
$round = is_string($_GET['round'] ?? null) ? $_GET['round'] : 'all';
// gets the selected patient id from the url and validates it as an integer
// defaults to 0 if no valid patient id is provided
$patientId = filter_var($_GET['patient_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
// validates the selected date and medication round using the validation functions using functions from validation.php
// stores the first validation error returned by either function
$error = validate_date($date, 'Date', true) ?: validate_in_list($round, $rounds, 'round');

// initialises an empty array to store patients with scheduled medications
$patients = [];
// initialises an empty array to store the selected patient's medications
$meds = [];
// initially no patient has been selected
$patient = null;
// stores the file path of the selected patient's photo
$photoPath = '';
// boolean to track for if a valid patient photo is available
$photoAvailable = false;
// gets the success or error message stored by dispense_save.php
$message = $_SESSION['round_message'] ?? '';
// gets any medication refusal warning stored in the session
$warning = $_SESSION['round_warning'] ?? '';
// gets the generated mailto link for notifying the facility director
$mailLink = $_SESSION['round_mailto'] ?? '';

// removes the variables from the session data as they are now stored locally
// prevents previous messages from being displayed again when the page is refreshed
unset($_SESSION['round_message'], $_SESSION['round_warning'], $_SESSION['round_mailto']);
// sql query to get the resident list
if (!$error) {
    // prepares an sql query to retrieve patients with medications scheduled for the selected date and round
    // count: counts the total scheduled doses for each patient
    // sum: counts the doses with a pending status for each patient
    // join: patient table, medication order and medication administration
    // where: filters the results by the selected date and round -> must satisfy one condition there
    // group by: combines the medication records belonging to each patient
    // order by: sorts the patients by room number followed by last name
    $stmt = $conn->prepare(
        "SELECT p.patient_id, p.first_name, p.last_name, p.room,
                p.date_of_birth, p.photo_path, COUNT(*) AS total,
                SUM(a.status = 'pending') AS pending
         FROM patient p
         JOIN medication_order o ON o.patient_id = p.patient_id
         JOIN medication_administration a ON a.order_id = o.order_id
         WHERE a.scheduled_date = ? AND (? = 'all' OR o.round = ?)
         GROUP BY p.patient_id, p.first_name, p.last_name, p.room,
                  p.date_of_birth, p.photo_path
         ORDER BY p.room, p.last_name"
    );
    // binds the date and round values to the sql placeholders
    // sss: means that each one is a string
    // round twice because it is used twice in the where line
    $stmt->bind_param('sss', $date, $round, $round);
    // executes the prepared sql query
    $stmt->execute();
    // gets all returned patient records as associative arrays
    // stores the records in the patients array
    $patients = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    // closes the prepared sql statement
    $stmt->close();

    // loops through each patient retrieved from the database
    foreach ($patients as $p) {
        // checks if the patient's id matches the selected patient id from the resident list
        // converts id to be an int before checking
        if ((int) $p['patient_id'] === $patientId) {
            // stores the matching patient's information
            $patient = $p;
            // stops the loop once the selected patient has been found
            break;
        }
    }

    // only retrieves medication information if a matching patient has been found
    if ($patient) {
        // prepares an sql query to retrieve the selected patient's medication information
        // join: patient table, medication order and medication administration
        // left join: retrieves the practitioner's name while retaining medications without a recorded practitioner
        // where: filters the medications by scheduled date, selected round and patient id
        // field: sorts the medication rounds in chronological order
        // medications within the same round are sorted by name and administration id
        $stmt = $conn->prepare(
            "SELECT a.admin_id, a.status, a.notes, a.administered_at,
                    m.name, m.strength, m.route, o.dose, o.round,
                    pr.full_name
             FROM medication_administration a
             JOIN medication_order o ON o.order_id = a.order_id
             JOIN medication m ON m.medication_id = o.medication_id
             LEFT JOIN practitioner pr ON pr.practitioner_id = a.practitioner_id
             WHERE a.scheduled_date = ? AND (? = 'all' OR o.round = ?)
                   AND o.patient_id = ?
             ORDER BY FIELD(o.round, 'morning', 'afternoon', 'evening'), m.name, a.admin_id"
        );
        // binds the submitted values to the sql placeholders
        // round is binded twice as it is used in the where statement twice
        $stmt->bind_param('sssi', $date, $round, $round, $patientId);
        // executes the prepared sql query
        $stmt->execute();
        // get all medication records as associative arrays
        // stores the records in the meds array
        $meds = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        // closes the prepared sql statement
        $stmt->close();

        // retrieves the patient's photo path or defaults to an empty string
        $photoPath = $patient['photo_path'] ?? '';
        // checks that the photo path is within the photos folder
        // only allows filenames containing letters, numbers, underscores, periods and hyphens
        // only allows jpg, jpeg and png files
        if (preg_match('~^photos/[A-Za-z0-9_.-]+\.(jpg|jpeg|png)$~i', $photoPath)) {
            $photoFile = realpath(__DIR__ . '/' . $photoPath);
            // get the directory/folder name that the photo is inside
            $photoFolder = realpath(__DIR__ . '/' . dirname($photoPath));
            // checks that the photo file path and folder path exists
            // checks that the photo is inside the folder
            // checks that the photo path is a file rather than a directory
            // condition set to true if all conditions are met
            $photoAvailable = $photoFile !== false &&
                $photoFolder !== false &&
                dirname($photoFile) === $photoFolder &&
                is_file($photoFile);
        }
    }
}
?>
<!-- html code for the medication dispensing page -->
<!doctype html>
<html lang="en">
<head>
    <!-- specifies the character encoding -->
    <meta charset="utf-8">
    <!-- scales the page to fit the user's device -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- title displayed in the browser tab -->
    <title>Medication rounds | CareCode</title>
    <!-- loads css style -->
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <!-- loads header and nav bar -->
    <?php require __DIR__ . '/header.php'; ?>

    <!-- main heading of the page -->
    <h1>Medication rounds</h1>
    <!-- container to display medication outcome messages -->
    <!-- aria-live allows screen readers to announce changes to the feedback content -->
    <!-- the id is used by script.js to locate and update this section -->
    <div id="round-feedback" aria-live="polite">
        <!-- checks if a medication outcome message exists -->
        <?php if ($message): ?>
            <!-- displays the success or failure message -->
            <p role="status"><?= h($message) ?></p>
        <?php endif; ?>
        <!-- checks if a refusal notification email link exists -->
        <?php if ($mailLink): ?>
            <!-- container for the refusal notification -->
            <!-- the class allows script.js to preserve previous refusal notifications -->
            <div class="refusal-notice">
                <!-- displays the refusal warning message -->
                <p><?= h($warning) ?></p>
                <!-- opens the practitioner's email application using the generated mailto link -->
                <a class="button" href="<?= h($mailLink) ?>">Notify facility director</a>
            </div>
        <!-- displays a warning if no valid email link could be generated -->
        <!-- generated by dispense_save.php and stored in session data -->
        <?php elseif ($warning): ?>
            <p class="refusal-notice" role="alert"><?= h($warning) ?></p>
        <?php endif; ?>
    </div>

    <!-- checks if the date or round validation returned an error -->
    <?php if ($error): ?>
        <!-- displays the validation error -->
        <p role="alert"><?= h($error) ?></p>
    <?php endif; ?>

    <!-- section containing the date and medication round filters -->
    <section>
        <!-- submits the selected date and round through url parameters using get -->
        <form method="get" class="filter-bar">
            <div>
                <!-- label for the scheduled date input -->
                <label for="date">Scheduled date</label>
                <!-- date input retains the currently selected date -->
                <!-- date is required for search -->
                <input type="date" id="date" name="date" value="<?= h($date) ?>" required>
            </div>
            <div>
                <!-- label for the medication round dropdown -->
                <label for="round">Round (optional)</label>
                <select id="round" name="round">
                    <!-- loops through the available medication rounds -->
                    <?php foreach ($rounds as $r): ?>
                        <!-- generates a dropdown option for each round -->
                        <!-- adds the selected attribute if the option matches the current round as it appears in the url -->
                        <option value="<?= h($r) ?>" <?= $r === $round ? 'selected' : '' ?>>
                            <!-- displays 'all rounds' for the all option -->
                            <!-- ucfirst capitalises the first character of the other round names -->
                            <?= $r === 'all' ? 'All rounds' : h(ucfirst($r)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- submits the selected date and round to reload the medication schedule -->
            <button type="submit">Load round</button>
        </form>
    </section>

    <!-- container for the resident list and medication information sections -->
    <div class="round-layout">
        <!-- left side containing the list of residents with scheduled medications -->
        <section>
            <h2>Residents</h2>
            <!-- checks if no patients were returned by the database query -->
            <?php if (!$patients): ?>
                <p>No scheduled medications for this date and round</p>
            <?php endif; ?>
            <!-- loops through all patients with scheduled medications -->
            <?php foreach ($patients as $p): ?>
                <!-- generates a hyperlink for each patient -->
                <!-- add the active class if the patient is currently selected (grey background) -->
                <!-- http_build_query generates url parameters to retain the selected date and round -->
                <!-- includes the patient id to identify the newly selected patient -->
                <a class="resident <?= (int) $p['patient_id'] === $patientId ? 'active' : '' ?>"
                   href="?<?= h(http_build_query([
                       'date' => $date,
                       'round' => $round,
                       'patient_id' => $p['patient_id']
                   ])) ?>">
                    <!-- combines and displays the patient's first and last name -->
                    <strong><?= h($p['first_name'] . ' ' . $p['last_name']) ?></strong>
                    <!-- displays the patient's room and the number of pending doses out of the total scheduled doses -->
                    <small>Room <?= h($p['room']) ?> · <?= h($p['pending']) ?> of <?= h($p['total']) ?> pending</small>
                </a>
            <?php endforeach; ?>
        </section>

        <!-- right side containing the selected patient's information and medications -->
        <section>
            <!-- checks if a valid patient has been selected -->
            <?php if ($patient): ?>
                <!-- container for the patient's information and photo -->
                <div class="patient-heading">
                    <div>
                        <!-- displays the selected patient's full name -->
                        <h2><?= h($patient['first_name'] . ' ' . $patient['last_name']) ?></h2>
                        <!-- displays additional patient information -->
                        <p class="muted">
                            ID <?= h($patientId) ?> · Room <?= h($patient['room']) ?> · DOB <?= h($patient['date_of_birth']) ?>
                        </p>
                    </div>
                    <!-- checks whether a valid patient photo is available -->
                    <?php if ($photoAvailable): ?>
                        <!-- displays the patient photo using the retrieved file path -->
                        <!-- alt provides a text description of the photo for accessibility -->
                        <img class="resident-photo" src="<?= h($photoPath) ?>" alt="<?= h('Photo of ' . $patient['first_name'] . ' ' . $patient['last_name']) ?>">
                    <!-- displays a placeholder if no valid photo is available -->
                    <?php else: ?>
                        <div class="resident-photo photo-placeholder">No photo available</div>
                    <?php endif; ?>
                </div>
                <!-- loops through all scheduled medications belonging to the selected patient -->
                <?php foreach ($meds as $m): ?>
                    <!-- creates a card for each scheduled medication dose -->
                    <!-- data admin id: allows script.js to identify and update the correct medication card -->
                    <article class="med-card" data-admin-id="<?= h($m['admin_id']) ?>">
                        <!-- container for the medication name, strength and scheduled round -->
                        <div class="med-heading">
                            <!-- combines and displays the medication name and strength -->
                            <h3><?= h($m['name'] . ' ' . $m['strength']) ?></h3>
                            <!-- displays the medication round with its first character capitalised -->
                            <span class="round-label"><?= h(ucfirst($m['round'])) ?></span>
                        </div>
                        <!-- displays the prescribed dose and route of administration -->
                        <p>Dose: <strong><?= h($m['dose']) ?></strong> · Route: <?= h(ucfirst($m['route'])) ?></p>
                        <!-- displays the current medication administration status -->
                        <!-- replaces spaces with hyphens to generate a valid individual css class name -->
                        <!-- allows different medication outcomes to have different styling -->
                        <span class="status <?= h(str_replace(' ', '-', $m['status'])) ?>">
                            <?= h(ucfirst($m['status'])) ?>
                        </span>
                        <!-- only displays the dispensing form if the medication is still pending -->
                        <?php if ($m['status'] === 'pending'): ?>
                            <!-- submits the medication outcome to dispense_save.php using POST -->
                            <!-- the dispense form class allows script.js to intercept the submission -->
                            <form method="post" action="dispense_save.php" class="dispense-form">
                                <!-- hidden inputs provide the information required to identify the medication record -->
                                <!-- stores the unique medication administration id -->
                                <input type="hidden" name="admin_id" value="<?= h($m['admin_id']) ?>">
                                <!-- stores the selected patient id -->
                                <input type="hidden" name="patient_id" value="<?= h($patientId) ?>">
                                <!-- stores the scheduled date of the medication -->
                                <input type="hidden" name="date" value="<?= h($date) ?>">
                                <!-- stores the actual round of the scheduled medication -->
                                <input type="hidden" name="round" value="<?= h($m['round']) ?>">
                                <!-- stores the currently selected round filter for the redirect -->
                                <input type="hidden" name="view_round" value="<?= h($round) ?>">
                                <!-- generates a unique label and input id using the administration id -->
                                <label for="status-<?= h($m['admin_id']) ?>">Outcome</label>
                                <!-- dropdown used to select the medication administration outcome -->
                                 <!-- required to select an administration outcome -->
                                <select required name="status" id="status-<?= h($m['admin_id']) ?>">
                                    <!-- default option prompts the practitioner to select an outcome -->
                                    <option value="">Choose outcome</option>
                                    <!-- loops through all medication outcomes -->
                                    <?php foreach ($statuses as $s): ?>
                                        <!-- generates the dropdown option for each medication outcome -->
                                        <!-- capitalises the first character for display purposes -->
                                        <option value="<?= h($s) ?>"><?= h(ucfirst($s)) ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <!-- label for the notes input -->
                                <label for="notes-<?= h($m['admin_id']) ?>">Notes (optional)</label>
                                <!-- optional notes field limited to 255 characters -->
                                <!-- generates a unique id using the administration id -->
                                <textarea name="notes" maxlength="255" id="notes-<?= h($m['admin_id']) ?>" rows="2"></textarea>
                                <!-- submits the medication outcome when clicked -->
                                <button type="submit">Save outcome</button>
                            </form>
                        <!-- displays the recorded information instead of a form if the medication is no longer pending -->
                        <?php else: ?>
                            <!-- displays the practitioner who recorded the outcome and the recorded date and time -->
                            <!-- defaults to unknown if the practitioner name is unavailable -->
                            <p>Recorded by <?= h($m['full_name'] ?? 'Unknown') ?> · <?= h($m['administered_at'] ?? '') ?></p>
                            <!-- displays any additional notes associated with the recorded outcome -->
                            <p><?= h($m['notes'] ?? '') ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <!-- displays instructions if no valid patient has been selected -->
            <?php else: ?>
                <h2>Select a resident</h2>
                <p>Select a resident from the list to review scheduled doses</p>
            <?php endif; ?>
        </section>
    </div>

    <!-- loads footer -->
    <?php require __DIR__ . '/footer.php'; ?>
    <!-- loads the external js file for medication form submission -->
    <script src="script.js" defer></script>
</body>
</html>