<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
$pdo = require __DIR__ . '/config/db.php';
requireStudentAreaAccess($pdo);

$isAdminPreview = hasAdminRole();
$studentName = sessionStudentName();
$exams = $pdo->query(
    'SELECT e.id, e.title, e.subject, e.created_at, COUNT(q.id) AS question_count
     FROM exams e
     LEFT JOIN questions q ON q.exam_id = e.id
     GROUP BY e.id, e.title, e.subject, e.created_at
     ORDER BY e.created_at DESC, e.id DESC'
)->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quiz Platform | Student Exams</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container nav-wrap">
            <a class="brand" href="<?= $isAdminPreview ? 'admin.php' : 'exams.php' ?>">Quiz Platform</a>
            <nav aria-label="Primary navigation">
                <?php if ($isAdminPreview): ?>
                    <a href="admin.php">Admin</a>
                    <a class="active" href="exams.php">Exam Preview</a>
                <?php else: ?>
                    <span class="nav-user">Signed in as <?= escapeHtml($studentName) ?></span>
                    <a class="active" href="exams.php">Student Exams</a>
                <?php endif; ?>
                <form method="post" action="logout.php" class="inline-form nav-logout-form">
                    <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                    <button class="nav-logout" type="submit">Logout</button>
                </form>
            </nav>
        </div>
    </header>

    <main class="container page-content">
        <section class="hero compact">
            <div>
                <p class="eyebrow"><?= $isAdminPreview ? 'Admin preview' : 'Student area' ?></p>
                <h1><?= $isAdminPreview ? 'Preview available exams' : 'Welcome, ' . escapeHtml($studentName) ?></h1>
                <p><?= $isAdminPreview ? 'You are viewing the student exam selection page as an administrator.' : 'Choose an exam to begin your attempt.' ?></p>
            </div>
        </section>

        <?php if ($exams === []): ?>
            <section class="panel empty-state large-empty">
                <h2>No exams are ready yet</h2>
                <p><?= $isAdminPreview ? 'Create the first exam from an uploaded image in the admin dashboard.' : 'Please check back after an administrator creates an exam.' ?></p>
                <?php if ($isAdminPreview): ?>
                    <a class="button" href="admin.php">Go to Admin</a>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <section class="exam-grid" aria-label="Available exams">
                <?php foreach ($exams as $exam): ?>
                    <article class="exam-card">
                        <div class="card-topline">
                            <span class="subject-tag"><?= escapeHtml($exam['subject']) ?></span>
                            <span><?= (int) $exam['question_count'] ?> question(s)</span>
                        </div>
                        <h2><?= escapeHtml($exam['title']) ?></h2>
                        <p class="muted">Created <?= escapeHtml(formatDateTime($exam['created_at'])) ?></p>
                        <a class="button" href="take_exam.php?exam_id=<?= (int) $exam['id'] ?>"><?= $isAdminPreview ? 'Preview Exam' : 'Start Exam' ?></a>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
