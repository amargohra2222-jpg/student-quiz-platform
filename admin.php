<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
requireAdminRole();
$pdo = require __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ocr_service.php';

$alert = null;
$createdExam = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!hasValidCsrfToken($_POST['csrf_token'] ?? null)) {
        $alert = ['type' => 'error', 'message' => 'Your session token was not valid. Please try again.'];
    } elseif ($action === 'add_student') {
        $username = (string) ($_POST['username'] ?? '');
        $usernameCheck = validateStudentUsername($username);
        if (!$usernameCheck['valid']) {
            $alert = ['type' => 'error', 'message' => $usernameCheck['message']];
        } else {
            $existingStudentStatement = $pdo->prepare(
                'SELECT id FROM students WHERE BINARY username = :username LIMIT 1'
            );
            $existingStudentStatement->execute(['username' => $username]);

            if ($existingStudentStatement->fetch() !== false) {
                $alert = ['type' => 'error', 'message' => 'This student username is already registered.'];
            } else {
                try {
                    $addStudentStatement = $pdo->prepare('INSERT INTO students (username) VALUES (:username)');
                    $addStudentStatement->execute(['username' => $username]);
                    $alert = ['type' => 'success', 'message' => 'The student username was added.'];
                } catch (Throwable) {
                    $alert = ['type' => 'error', 'message' => 'The student username could not be added.'];
                }
            }
        }
    } elseif ($action === 'delete_student') {
        $studentId = positiveInteger($_POST['student_id'] ?? null);
        if ($studentId === null) {
            $alert = ['type' => 'error', 'message' => 'The selected student is not valid.'];
        } else {
            $deleteStudentStatement = $pdo->prepare('DELETE FROM students WHERE id = :id');
            $deleteStudentStatement->execute(['id' => $studentId]);
            $alert = ['type' => 'success', 'message' => $deleteStudentStatement->rowCount() === 1 ? 'The student username was deleted.' : 'The selected student was not found.'];
        }
    } elseif ($action === 'delete_exam') {
        $examId = positiveInteger($_POST['exam_id'] ?? null);
        if ($examId === null) {
            $alert = ['type' => 'error', 'message' => 'The selected exam is not valid.'];
        } else {
            $statement = $pdo->prepare('DELETE FROM exams WHERE id = :id');
            $statement->execute(['id' => $examId]);
            $alert = ['type' => 'success', 'message' => $statement->rowCount() === 1 ? 'The exam was deleted.' : 'The selected exam was not found.'];
        }
    } elseif ($action === 'create_exam') {
        $upload = $_FILES['exam_image'] ?? null;
        $maximumBytes = 5 * 1024 * 1024;

        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $alert = ['type' => 'error', 'message' => 'Please choose an image file to upload.'];
        } elseif ((int) $upload['size'] > $maximumBytes) {
            $alert = ['type' => 'error', 'message' => 'The image must be 5 MB or smaller.'];
        } elseif (!is_uploaded_file((string) $upload['tmp_name'])) {
            $alert = ['type' => 'error', 'message' => 'The image upload could not be verified.'];
        } else {
            $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = $fileInfo === false ? false : finfo_file($fileInfo, (string) $upload['tmp_name']);
            if ($fileInfo !== false) {
                finfo_close($fileInfo);
            }
            $allowedFiles = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];
            $providedExtension = strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION));

            if (!isset($allowedFiles[$mimeType]) || !in_array($providedExtension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $alert = ['type' => 'error', 'message' => 'Only JPEG, PNG, and WebP image files are allowed.'];
            } else {
                $uploadDirectory = __DIR__ . '/uploads';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    $alert = ['type' => 'error', 'message' => 'The uploads folder could not be created.'];
                } else {
                    $storedFilename = bin2hex(random_bytes(16)) . '.' . $allowedFiles[$mimeType];
                    $destination = $uploadDirectory . '/' . $storedFilename;

                    if (!move_uploaded_file((string) $upload['tmp_name'], $destination)) {
                        $alert = ['type' => 'error', 'message' => 'The uploaded image could not be saved.'];
                    } else {
                        try {
                            $rawText = extractTextFromImage($destination);
                            $questions = parseQuestionsFromOcrText($rawText);
                            if ($questions === []) {
                                throw new RuntimeException('No readable question content was found in the image.');
                            }

                            $baseName = pathinfo((string) $upload['name'], PATHINFO_FILENAME);
                            $suggestedTitle = trim(preg_replace('/[-_]+/', ' ', $baseName) ?? '');
                            $title = trim((string) ($_POST['title'] ?? ''));
                            $title = $title === '' ? ($suggestedTitle !== '' ? ucwords($suggestedTitle) : 'Image Exam') . ' - ' . date('Y-m-d H-i-s') : $title;
                            $subject = trim((string) ($_POST['subject'] ?? ''));
                            $subject = $subject === '' ? 'General' : $subject;

                            $pdo->beginTransaction();
                            $examStatement = $pdo->prepare(
                                'INSERT INTO exams (title, subject, source_image) VALUES (:title, :subject, :source_image)'
                            );
                            $examStatement->execute([
                                'title' => mb_substr($title, 0, 255),
                                'subject' => mb_substr($subject, 0, 120),
                                'source_image' => 'uploads/' . $storedFilename,
                            ]);
                            $examId = (int) $pdo->lastInsertId();
                            $questionStatement = $pdo->prepare(
                                'INSERT INTO questions (exam_id, question_number, question_text, option_a, option_b, option_c, option_d, correct_option)
                                 VALUES (:exam_id, :question_number, :question_text, :option_a, :option_b, :option_c, :option_d, :correct_option)'
                            );

                            foreach ($questions as $question) {
                                $questionStatement->execute([
                                    'exam_id' => $examId,
                                    'question_number' => $question['question_number'],
                                    'question_text' => $question['question_text'],
                                    'option_a' => $question['option_a'],
                                    'option_b' => $question['option_b'],
                                    'option_c' => $question['option_c'],
                                    'option_d' => $question['option_d'],
                                    'correct_option' => $question['correct_option'],
                                ]);
                            }

                            $pdo->commit();
                            $createdExam = ['id' => $examId, 'title' => $title, 'count' => count($questions)];
                            $fallbackNote = trim(OCR_API_KEY) === '' ? ' The built-in sample OCR content was used because no OCR API key is configured.' : '';
                            $alert = ['type' => 'success', 'message' => 'The exam was created with ' . count($questions) . ' question(s).' . $fallbackNote];
                        } catch (Throwable $exception) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $alert = ['type' => 'error', 'message' => 'The exam could not be created. Please check the database settings and try again.'];
                        }
                    }
                }
            }
        }
    }
}

$examList = $pdo->query(
    'SELECT e.id, e.title, e.subject, e.created_at, COUNT(q.id) AS question_count
     FROM exams e
     LEFT JOIN questions q ON q.exam_id = e.id
     GROUP BY e.id, e.title, e.subject, e.created_at
     ORDER BY e.created_at DESC, e.id DESC'
)->fetchAll();

$studentList = $pdo->query(
    'SELECT id, username, created_at FROM students ORDER BY created_at DESC, id DESC'
)->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quiz Platform | Admin</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container nav-wrap">
            <a class="brand" href="admin.php">Quiz Platform</a>
            <nav aria-label="Primary navigation">
                <a class="active" href="admin.php">Admin</a>
                <a href="exams.php">Exam Preview</a>
                <form method="post" action="logout.php" class="inline-form nav-logout-form">
                    <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                    <button class="nav-logout" type="submit">Logout</button>
                </form>
            </nav>
        </div>
    </header>

    <main class="container page-content">
        <section class="hero">
            <div>
                <p class="eyebrow">Admin dashboard</p>
                <h1>Create an exam from one image</h1>
                <p>Upload an exam image and the platform extracts questions, options, and available answer markings automatically.</p>
            </div>
            <a class="button secondary" href="exams.php">Preview Student Exams</a>
        </section>

        <?php if ($alert !== null): ?>
            <div class="alert <?= escapeHtml($alert['type']) ?>" role="status"><?= escapeHtml($alert['message']) ?></div>
        <?php endif; ?>

        <?php if ($createdExam !== null): ?>
            <section class="created-summary" aria-label="Created exam summary">
                <strong><?= escapeHtml($createdExam['title']) ?></strong>
                <span><?= (int) $createdExam['count'] ?> question(s) saved.</span>
                <a href="take_exam.php?exam_id=<?= (int) $createdExam['id'] ?>">Open this exam</a>
            </section>
        <?php endif; ?>

        <section class="panel upload-panel">
            <div class="section-heading">
                <div>
                    <h2>Image-to-Exam Generator</h2>
                    <p>JPEG, PNG, or WebP. Maximum file size: 5 MB.</p>
                </div>
            </div>
            <form method="post" enctype="multipart/form-data" data-upload-form>
                <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                <input type="hidden" name="action" value="create_exam">
                <div class="form-grid">
                    <label>
                        Exam Title <span class="optional">Optional</span>
                        <input type="text" name="title" maxlength="255" placeholder="Generated from the image name if blank">
                    </label>
                    <label>
                        Subject <span class="optional">Optional</span>
                        <input type="text" name="subject" maxlength="120" value="General" placeholder="General">
                    </label>
                </div>
                <label class="file-picker">
                    <span>Exam Image</span>
                    <input type="file" name="exam_image" accept="image/jpeg,image/png,image/webp" required data-image-input>
                    <span class="file-name" data-file-name>No image selected</span>
                </label>
                <img class="image-preview" data-image-preview alt="Selected image preview" hidden>
                <p class="help-text">Add an OCR.space key in <code>config/db.php</code> for real image text extraction. Without one, the app uses a ready-to-test sample extraction.</p>
                <button class="button" type="submit" data-submit-button>Create Exam from Image</button>
            </form>
        </section>

        <section class="panel">
            <div class="section-heading">
                <div>
                    <h2>Manage Students</h2>
                    <p>Add and manage the student usernames allowed to sign in.</p>
                </div>
            </div>
            <form method="post" class="student-management-form">
                <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                <input type="hidden" name="action" value="add_student">
                <label for="student-username">
                    Student Username
                    <input id="student-username" type="text" name="username" pattern="[a-z][a-z0-9._]{2,29}" minlength="3" maxlength="30" autocapitalize="none" spellcheck="false" title="3 to 30 lowercase characters, starting with a letter" required placeholder="For example: alex.smith">
                </label>
                <p class="username-hint">3–30 lowercase characters. Start with a letter; use letters, numbers, periods, or underscores only.</p>
                <button class="button" type="submit">Add Student</button>
            </form>

            <?php if ($studentList === []): ?>
                <div class="empty-state compact-empty">No student usernames have been registered yet.</div>
            <?php else: ?>
                <div class="table-wrap management-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentList as $student): ?>
                                <tr>
                                    <td><?= escapeHtml($student['username']) ?></td>
                                    <td><?= escapeHtml(formatDateTime($student['created_at'])) ?></td>
                                    <td class="table-actions">
                                        <form method="post" class="inline-form" data-delete-student-form>
                                            <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="delete_student">
                                            <input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
                                            <button class="text-button danger" type="submit">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="section-heading">
                <div>
                    <h2>Existing Exams</h2>
                    <p><?= count($examList) ?> exam(s) available.</p>
                </div>
            </div>
            <?php if ($examList === []): ?>
                <div class="empty-state">No exams have been created yet. Upload an image above to get started.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Exam</th>
                                <th>Subject</th>
                                <th>Questions</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($examList as $exam): ?>
                                <tr>
                                    <td><?= escapeHtml($exam['title']) ?></td>
                                    <td><?= escapeHtml($exam['subject']) ?></td>
                                    <td><?= (int) $exam['question_count'] ?></td>
                                    <td><?= escapeHtml(formatDateTime($exam['created_at'])) ?></td>
                                    <td class="table-actions">
                                        <a class="text-link" href="take_exam.php?exam_id=<?= (int) $exam['id'] ?>">Open</a>
                                        <form method="post" class="inline-form" data-delete-form>
                                            <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="delete_exam">
                                            <input type="hidden" name="exam_id" value="<?= (int) $exam['id'] ?>">
                                            <button class="text-button danger" type="submit">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
    <script src="assets/script.js"></script>
</body>
</html>
