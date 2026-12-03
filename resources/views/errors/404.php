<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - ไม่พบหน้าที่ค้นหา</title>
    <link rel="stylesheet" href="<?= \App\Core\View::url('error.css') ?>">
</head>
<body>
    <main class="card">
        <p class="code sky">404</p>
        <h1>ไม่พบหน้าที่ค้นหา</h1>
        <p>หน้าที่คุณต้องการไม่มีอยู่หรือถูกย้ายไปแล้ว</p>
        <a class="link" href="<?= \App\Core\View::url('/') ?>">
            <span>กลับหน้าหลัก</span>
        </a>
    </main>
</body>
</html>
