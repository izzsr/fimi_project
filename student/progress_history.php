<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = "Progress History";

include __DIR__ . '/../includes/header.php';
?>

<main class="progress-history">

    <h1>Progress History</h1>
    <p>View your quiz results and learning progress.</p>

    <section class="history-section">

        <h2>Quiz History</h2>

        <table border="1">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Quiz Title</th>
                    <th>Score</th>
                    <th>Date Completed</th>
                </tr>
            </thead>

            <tbody>
                <tr>
                    <td colspan="4">
                        Quiz history is not available yet.
                    </td>
                </tr>
            </tbody>
        </table>

    </section>

    <section class="quick-actions">

        <p>
            <a href="generate_pdf.php">
                Download PDF Report
            </a>
        </p>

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