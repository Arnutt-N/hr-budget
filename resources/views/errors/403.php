<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 - ไม่มีสิทธิ์เข้าถึง</title>
    <link rel="stylesheet" href="<?= \App\Core\View::url('error.css') ?>">
</head>
<body>
    <main class="card">
        <p class="code red">403</p>
        <h1>ไม่มีสิทธิ์เข้าถึง</h1>
        <p>คุณไม่มีสิทธิ์ในการเข้าถึงหน้านี้</p>
        <a class="link" href="<?= \App\Core\View::url('/') ?>">
            <span>กลับหน้าหลัก</span>
        </a>
    </main>
</body>
</html>
