<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = "Student Dashboard";

include __DIR__ . '/../includes/header.php';
?>

<main class="student-dashboard">

    <h1>Student Dashboard</h1>
    <p>Welcome to FiMi (FitMind).</p>

    <section class="dashboard-summary">

        <div class="dashboard-card">
            <h2>Quizzes Completed</h2>
            <p>Not available yet</p>
        </div>

        <div class="dashboard-card">
            <h2>Average Score</h2>
            <p>Not available yet</p>
        </div>

        <div class="dashboard-card">
            <h2>Learning Progress</h2>
            <p>Not available yet</p>
        </div>

    </section>

    <section class="quick-actions">

        <h2>Quick Actions</h2>

        <a href="view_notes.php">View Notes</a>

        <a href="take_quiz.php">Take Quiz</a>

        <a href="progress_history.php">
            Progress History
        </a>

        <a href="generate_pdf.php">
            Download PDF Report
        </a>

    </section>

</main>

<?php
include __DIR__ . '/../includes/footer.php';
?>