<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>505 - HTTP Version Not Supported</title>
    <link rel="stylesheet" href="<?= \App\Core\View::url('error.css') ?>">
</head>
<body>
    <main class="card">
        <p class="code slate">505</p>
        <h1>HTTP Version Not Supported</h1>
        <p>เซิร์ฟเวอร์ไม่รองรับเวอร์ชันของ HTTP protocol ที่ใช้งาน</p>
        <a class="link" href="<?= \App\Core\View::url('/') ?>">
            <span>กลับหน้าหลัก</span>
        </a>
    </main>
</body>
</html>
