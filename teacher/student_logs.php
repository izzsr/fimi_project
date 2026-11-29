<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = "Student Logs";

include __DIR__ . '/../includes/header.php';
?>

<main class="student-logs">

    <h1>Student Logs</h1>
    <p>View student activities and academic performance.</p>

    <section class="logs-section">

        <h2>Student Performance Records</h2>

        <table border="1">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Student Name</th>
                    <th>Quiz Title</th>
                    <th>Score</th>
                    <th>Date Completed</th>
                </tr>
            </thead>

            <tbody>
                <tr>
                    <td colspan="5">
                        Student records are not available yet.
                    </td>
                </tr>
            </tbody>
        </table>

    </section>

    <section class="quick-actions">

        <p>
            <a href="dashboard.php">
                Back to Dashboard
            </a>
        </p>

    </section>

</main>

<?php
include __DIR__ . '/../includes/footer.php';
?>