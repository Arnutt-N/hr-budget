<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>504 - Gateway Timeout</title>
    <link rel="stylesheet" href="<?= \App\Core\View::url('error.css') ?>">
</head>
<body>
    <main class="card">
        <p class="code yellow">504</p>
        <h1>Gateway Timeout</h1>
        <p>การเชื่อมต่อกับเซิร์ฟเวอร์ใช้เวลานานเกินไป (Request Timeout)</p>
        <a class="link" href="<?= \App\Core\View::url('/') ?>">
            <span>กลับหน้าหลัก</span>
        </a>
    </main>
</body>
</html>
