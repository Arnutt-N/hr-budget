<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>502 - Bad Gateway</title>
    <link rel="stylesheet" href="<?= \App\Core\View::url('error.css') ?>">
</head>
<body>
    <main class="card">
        <p class="code red">502</p>
        <h1>Bad Gateway</h1>
        <p>เกิดข้อผิดพลาดในการเชื่อมต่อกับเซิร์ฟเวอร์ (Invalid Response from Upstream)</p>
        <a class="link" href="<?= \App\Core\View::url('/') ?>">
            <span>กลับหน้าหลัก</span>
        </a>
    </main>
</body>
</html>
