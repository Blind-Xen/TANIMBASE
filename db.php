<?php
// ══════════════════════════════════════════════
// db.php — TanimBase Database Connection
// ══════════════════════════════════════════════

$host = "localhost";
$user = "root";       // default XAMPP username
$pass = "";           // default XAMPP password (blank)
$db   = "tanimbase_db";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die(json_encode([
        "success" => false,
        "error"   => "Database connection failed: " . mysqli_connect_error()
    ]));
}

mysqli_set_charset($conn, "utf8");
?>