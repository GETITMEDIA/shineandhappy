<?php
$files = [
    __DIR__ . '/../index.html',
    __DIR__ . '/../admin-main/includes/layout.php'
];
foreach ($files as $f) {
    if (file_exists($f)) {
        $c = file_get_contents($f);
        $c = str_replace("\r\n", "\n", $c);
        file_put_contents($f, $c);
        echo "Normalized: " . basename($f) . PHP_EOL;
    }
}
