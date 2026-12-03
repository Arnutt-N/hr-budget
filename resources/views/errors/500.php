<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>500 Internal Server Error</title>
    <link rel="stylesheet" href="<?= \App\Core\View::url('error.css') ?>">
</head>
<body>
    <main class="card">
        <div class="icon">!</div>
        <h1>500 Server Error</h1>
        <p>เกิดข้อผิดพลาดภายในระบบ กรุณาลองใหม่อีกครั้ง หรือติดต่อผู้ดูแลระบบ</p>
        <?php if (!empty($exception) && ($_ENV['APP_DEBUG'] ?? false) === 'true'): ?>
        <div class="details">
            <p class="red"><?= \App\Core\View::e(get_class($exception)) ?>: <?= \App\Core\View::e($exception->getMessage()) ?></p>
            <pre><?= \App\Core\View::e($exception->getTraceAsString()) ?></pre>
        </div>
        <?php endif; ?>
        <div class="actions">
            <a class="button" href="<?= \App\Core\View::url('/') ?>">กลับหน้าหลัก</a>
        </div>
    </main>
</body>
</html>
