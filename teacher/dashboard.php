<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = "Teacher Dashboard";

include __DIR__ . '/../includes/header.php';
?>

<main class="teacher-dashboard">

    <h1>Teacher Dashboard</h1>
    <p>Welcome to FiMi Teacher Dashboard.</p>

    <section class="dashboard-summary">

        <div class="dashboard-card">
            <h2>Total Students</h2>
            <p>Not available yet</p>
        </div>

        <div class="dashboard-card">
            <h2>Total Quizzes</h2>
            <p>Not available yet</p>
        </div>

        <div class="dashboard-card">
            <h2>Average Student Score</h2>
            <p>Not available yet</p>
        </div>

    </section>

    <section class="quick-actions">

        <h2>Quick Actions</h2>

        <a href="manage_notes.php">Manage Notes</a>

        <a href="manage_questions.php">Manage Questions</a>

        <a href="student_logs.php">View Student Logs</a>

    </section>

</main>

<?php
include __DIR__ . '/../includes/footer.php';
?>