<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
$pdo = require __DIR__ . '/config/db.php';
requireStudentAreaAccess($pdo);

$isAdminPreview = hasAdminRole();
$studentName = sessionStudentName();
$examId = positiveInteger($_GET['exam_id'] ?? null);
$error = null;
$exam = null;
$questions = [];
$results = null;

if ($examId === null) {
    $error = 'Please choose a valid exam before starting.';
} else {
    $examStatement = $pdo->prepare('SELECT id, title, subject, created_at FROM exams WHERE id = :id');
    $examStatement->execute(['id' => $examId]);
    $exam = $examStatement->fetch();

    if ($exam === false) {
        $error = 'This exam was not found. It may have been removed.';
    }
}

if ($error === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hasValidCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Your session token was not valid. Please return to the exam list and try again.';
    } else {
        $answerInput = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
        $gradeStatement = $pdo->prepare(
            'SELECT id, question_number, question_text, option_a, option_b, option_c, option_d, correct_option
             FROM questions
             WHERE exam_id = :exam_id
             ORDER BY question_number ASC, id ASC'
        );
        $gradeStatement->execute(['exam_id' => $examId]);
        $gradingQuestions = $gradeStatement->fetchAll();

        if ($gradingQuestions === []) {
            $error = 'This exam does not have any questions yet.';
        } else {
            $score = 0;
            $breakdown = [];
            foreach ($gradingQuestions as $question) {
                $chosen = strtoupper((string) ($answerInput[(string) $question['id']] ?? ''));
                $chosen = in_array($chosen, ['A', 'B', 'C', 'D'], true) ? $chosen : null;
                $isCorrect = $chosen !== null && $chosen === $question['correct_option'];
                if ($isCorrect) {
                    $score++;
                }
                $breakdown[] = [
                    'number' => $question['question_number'],
                    'text' => $question['question_text'],
                    'chosen' => $chosen,
                    'correct' => $question['correct_option'],
                    'is_correct' => $isCorrect,
                ];
            }

            $total = count($gradingQuestions);
            $percentage = (int) round(($score / $total) * 100);
            $saveStatement = $pdo->prepare(
                'INSERT INTO submissions (exam_id, student_name, score, total_questions) VALUES (:exam_id, :student_name, :score, :total_questions)'
            );
            $saveStatement->execute([
                'exam_id' => $examId,
                'student_name' => $studentName,
                'score' => $score,
                'total_questions' => $total,
            ]);
            $results = ['score' => $score, 'total' => $total, 'percentage' => $percentage, 'breakdown' => $breakdown];
        }
    }
}

if ($error === null && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $questionStatement = $pdo->prepare(
        'SELECT id, question_number, question_text, option_a, option_b, option_c, option_d
         FROM questions
         WHERE exam_id = :exam_id
         ORDER BY question_number ASC, id ASC'
    );
    $questionStatement->execute(['exam_id' => $examId]);
    $questions = $questionStatement->fetchAll();
    if ($questions === []) {
        $error = 'This exam does not have any questions yet.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quiz Platform | Take Exam</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container nav-wrap">
            <a class="brand" href="<?= $isAdminPreview ? 'admin.php' : 'exams.php' ?>">Quiz Platform</a>
            <nav aria-label="Primary navigation">
                <?php if ($isAdminPreview): ?>
                    <a href="admin.php">Admin</a>
                    <a href="exams.php">Exam Preview</a>
                <?php else: ?>
                    <span class="nav-user">Signed in as <?= escapeHtml($studentName) ?></span>
                    <a href="exams.php">Student Exams</a>
                <?php endif; ?>
                <form method="post" action="logout.php" class="inline-form nav-logout-form">
                    <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                    <button class="nav-logout" type="submit">Logout</button>
                </form>
            </nav>
        </div>
    </header>

    <main class="container page-content narrow-content">
        <?php if ($error !== null): ?>
            <section class="panel error-page">
                <p class="eyebrow">Exam unavailable</p>
                <h1>We could not open this exam</h1>
                <p><?= escapeHtml($error) ?></p>
                <a class="button" href="exams.php">Back to Exams</a>
            </section>
        <?php elseif ($results !== null): ?>
            <section class="result-hero">
                <p class="eyebrow">Exam complete</p>
                <h1>Nice work, <?= escapeHtml($studentName) ?>!</h1>
                <div class="score-display">
                    <strong><?= (int) $results['score'] ?>/<?= (int) $results['total'] ?></strong>
                    <span><?= (int) $results['percentage'] ?>%</span>
                </div>
                <p>You answered <?= (int) $results['score'] ?> of <?= (int) $results['total'] ?> questions correctly.</p>
                <a class="button secondary" href="exams.php">Choose Another Exam</a>
            </section>

            <section class="result-list" aria-label="Answer breakdown">
                <h2>Answer Breakdown</h2>
                <?php foreach ($results['breakdown'] as $item): ?>
                    <article class="result-item <?= $item['is_correct'] ? 'correct' : 'incorrect' ?>">
                        <div>
                            <span class="result-status"><?= $item['is_correct'] ? 'Correct' : 'Review' ?></span>
                            <h3><?= (int) $item['number'] ?>. <?= escapeHtml($item['text']) ?></h3>
                        </div>
                        <p>Your answer: <strong><?= escapeHtml($item['chosen'] ?? 'Not answered') ?></strong></p>
                        <p>Correct answer: <strong><?= escapeHtml($item['correct']) ?></strong></p>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php else: ?>
            <section class="exam-heading">
                <p class="eyebrow"><?= escapeHtml($exam['subject']) ?></p>
                <h1><?= escapeHtml($exam['title']) ?></h1>
                <p><?= count($questions) ?> question(s) · <?= $isAdminPreview ? 'Admin preview' : 'Student: ' . escapeHtml($studentName) ?></p>
            </section>

            <form method="post" class="quiz-form" data-quiz-form>
                <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                <?php foreach ($questions as $index => $question): ?>
                    <fieldset class="question-card">
                        <legend><span class="question-number"><?= (int) ($index + 1) ?></span><?= escapeHtml($question['question_text']) ?></legend>
                        <?php foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $letter => $column): ?>
                            <label class="option-label">
                                <input type="radio" name="answers[<?= (int) $question['id'] ?>]" value="<?= $letter ?>">
                                <span class="option-letter"><?= $letter ?></span>
                                <span><?= escapeHtml($question[$column]) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
                <button class="button wide-button" type="submit" data-submit-button>Submit Exam</button>
            </form>
        <?php endif; ?>
    </main>
    <script src="assets/script.js"></script>
</body>
</html>
