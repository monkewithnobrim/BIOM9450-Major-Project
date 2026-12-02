<?php
// index.php: provides the homepage for the website
// it displays an overview/ states of the database (registered residents, scheduled medication doses and pending does)
// query patients and medications to be displayed in the homepage

// loads the auth functionality to ensure the user is logged in
require_once __DIR__ . '/auth.php';
// connecting to the medication db
require_once __DIR__ . '/db.php';

// queries patient able to count the total number of registered patients
// fetch_assoc: gets the results as an associative array -> 'total' is stored in patientscount
$patientsCount = $conn->query('SELECT COUNT(*) AS total FROM patient')->fetch_assoc()['total'];
// queries the medication administration table
// count: total number of schedule medication does
// sum: counts the nummber of pending does
// coalesce: returns 0 if sum is null
$counts = $conn->query(" SELECT COUNT(*) AS total, COALESCE(SUM(status = 'pending'), 0) AS pending FROM medication_administration")->fetch_assoc();
?>
<!-- html code for the homepage -->
<!doctype html>
<html lang="en">
<head>
    <!-- specifies the character encoding -->
    <meta charset="utf-8">
    <!-- scales the page to fit the user's device -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- title displayed in the browser tab -->
    <title>Homepage | CareCode</title>
    <!-- loads css style -->
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <!-- loads header and nav bar -->
    <?php require __DIR__ . '/header.php'; ?>
    <!-- welcome message -->
    <section class="hero-panel">
        <p class="eyebrow">PRACTITIONER WORKSPACE</p>
        <!-- get the user's full name from the session data -->
        <h1>Welcome, <?= h($_SESSION['full_name']) ?></h1>
        <p class="muted">
            Overview of residents, scheduled medications and pending doses
        </p>
    </section>
    <!-- container for the statistic cards -->
    <div class="cards">
        <!-- display total number of registered residents -->
        <div class="metric-card">
            <p class="metric-label">Registered residents</p>
            <div class="metric"><?= h($patientsCount) ?></div>
        </div>
        <!-- display the total number of medication admin records -->
        <div class="metric-card">
            <p class="metric-label">Scheduled medication doses</p>
            <div class="metric"><?= h($counts['total']) ?></div>
        </div>
        <!-- displays the total number of pending medication doses -->
        <div class="metric-card">
            <p class="metric-label">Pending doses</p>
            <div class="metric"><?= h($counts['pending']) ?></div>
        </div>
    </div>
    <h2>Quick access</h2>
    <!-- grid container for the quick access cards -->
    <div class="quick-grid">
        <!-- access to medication rounds -->
        <section>
            <h3>Medication rounds</h3>
            <p>Review scheduled medications and record medication administration </p>
            <a class="button" href="dispensing.php">Open medication rounds</a>
        </section>
        <!-- access to patient records -->
        <section>
            <h3>Patient records</h3>
            <p>Browse, search and update resident information</p>
            <a class="button" href="patient_search.php">View patients</a>
        </section>
        <!-- access to medication reports -->
        <section>
            <h3>Medication reports</h3>
            <p>Review historical and current medication administration records</p>
            <a class="button" href="medication_report.php">View reports</a>
        </section>
    </div>
    <!-- loads footer -->
    <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>