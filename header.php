<?php
// header.php: provides a header and navigation bar across all pages

// loads the auth functionality to ensure the user is logged in
require_once __DIR__ . '/auth.php';

// storing the file names and the display name for the navigation bar
// entire navigation bar generated using a loop
$navLinks = [
    'index.php' => 'Homepage',
    'dispensing.php' => 'Medication rounds',
    'patient_search.php' => 'Patients',
    'add_patient.php' => 'Add patient',
    'medication_report.php' => 'Reports'
];
?>
<!-- creating a header across all pages -->
<header class="site-header">
    <!-- clicking the logo redirects to the homepage -->
    <a class="brand" href="index.php">
        <!-- displays the CareCode logo image -->
        <img class="brand-mark" src="images/logo.png" alt="" width="48" height="48">
        <!-- grouping the website name and tagline together -->
        <span class="brand-text">
            <span class="brand-name">CareCode</span>
            <span class="brand-tagline">Medication Management</span>
        </span>
    </a>

    <!-- displays the current user's account information -->
    <div class="account">
        <!-- gets the user's full name from the session data and displaying it -->
        <span>Signed in as <strong><?= h($_SESSION['full_name']) ?></strong></span>

        <!-- POST request sent to logout.php when button is clicked -->
        <form method="post" action="logout.php">
            <!-- creating the button -->
            <button class="secondary" type="submit">Sign out</button>
        </form>
    </div>
</header>

<!-- main navigation bar -->
<nav class="site-nav" aria-label="Main navigation">
    <!-- loops through the nav array -->
    <!-- url is the php link while label is the name of the page -->
    <?php foreach ($navLinks as $url => $label): ?>
        <!-- creates a hyperlink for each page using the url -->
        <!-- true statement hyperlink would look like href="dispensing.php" aria-current="page" -->
        <!-- using helper function: that converts special html characters to their safe equivalent -->
        <a href="<?= h($url) ?>"
           <?php
           // checks if the navigation link matches the current page
           // global variable that gets the path of the php script being executed
           // basename(): php function that gets the filename of a path
           if (basename($_SERVER['SCRIPT_NAME']) === $url) {
                // insert this into the html -> otherwise no tag is inserted
                // style will make it so that the background is grey
               echo 'aria-current="page"';
           }
           ?>>
           <!-- outputs the display name stored in $label -->
            <?= h($label) ?>
        </a>
    <!-- ending the loop when each element in nav array is processed -->
    <?php endforeach; ?>
</nav>

<!-- open the main content section -->
<main class="workspace">