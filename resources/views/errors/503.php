<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>503 - Service Unavailable</title>
    <link rel="stylesheet" href="<?= \App\Core\View::url('error.css') ?>">
</head>
<body>
    <main class="card">
        <p class="code orange">503</p>
        <h1>Service Unavailable</h1>
        <p>ระบบไม่สามารถให้บริการได้ในขณะนี้ (อาจอยู่ระหว่างปิดปรับปรุง)</p>
        <a class="link" href="<?= \App\Core\View::url('/') ?>">
            <span>ลองใหม่อีกครั้ง</span>
        </a>
    </main>
</body>
</html>
