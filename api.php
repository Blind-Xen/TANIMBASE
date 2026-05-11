<?php
// ══════════════════════════════════════════════
// api.php — TanimBase API
// Handles GET requests from tanimbase.js
//
// Endpoints:
//   api.php                  → returns all plants
//   api.php?id=1             → returns one plant by id
//   api.php?tag=medicinal    → returns plants filtered by tag
//   api.php?search=malunggay → returns plants matching search
// ══════════════════════════════════════════════

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

require_once "db.php";

// ── Helper: format a plant row into a clean array ──
// Keys match exactly what tanimbase.js expects (flat, camelCase)
function formatPlant($row) {
    return [
        "id"             => (int) $row["id"],
        "localName"      => $row["local_name"],
        "sciName"        => $row["sci_name"],
        "family"         => $row["family"],
        "alsoKnown"      => $row["also_known"] ? array_map("trim", explode(",", $row["also_known"])) : [],
        "emoji"          => $row["emoji"],
        "tags"           => $row["tags"] ? array_map("trim", explode(",", $row["tags"])) : [],
        "description"    => $row["description"],
        "uses"           => json_decode($row["uses"], true) ?? [],
        "careWater"      => $row["care_water"],
        "careLight"      => $row["care_light"],
        "careSoil"       => $row["care_soil"],
        "careGrowth"     => $row["care_growth"],
        "careDifficulty" => $row["care_difficulty"],
        "warnings"       => $row["warnings"],
        "regions"        => $row["regions"] ? array_map("trim", explode(",", $row["regions"])) : [],
        "height"         => $row["height"],
        "lifespan"       => $row["lifespan"],
        "flowerColor"    => $row["flower_color"],
        "harvestTime"    => $row["harvest_time"],
        "image"          => $row["image"] // filename only e.g. malunggay.jpg
    ];
}

// ── Route the request ──

// GET single plant by id
if (isset($_GET["id"])) {
    $id   = (int) $_GET["id"];
    $sql  = "SELECT * FROM plants WHERE id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row    = mysqli_fetch_assoc($result);

    if ($row) {
        echo json_encode(["success" => true, "plant" => formatPlant($row)]);
    } else {
        echo json_encode(["success" => false, "error" => "Plant not found."]);
    }

// GET plants filtered by tag
} elseif (isset($_GET["tag"]) && $_GET["tag"] !== "all") {
    $tag  = "%" . mysqli_real_escape_string($conn, $_GET["tag"]) . "%";
    $sql  = "SELECT * FROM plants WHERE tags LIKE ? ORDER BY local_name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "s", $tag);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $plants = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $plants[] = formatPlant($row);
    }
    echo json_encode(["success" => true, "plants" => $plants]);

// GET plants by search keyword
} elseif (isset($_GET["search"]) && $_GET["search"] !== "") {
    $q   = "%" . mysqli_real_escape_string($conn, $_GET["search"]) . "%";
    $sql = "SELECT * FROM plants
            WHERE local_name  LIKE ?
               OR sci_name    LIKE ?
               OR family      LIKE ?
               OR also_known  LIKE ?
               OR description LIKE ?
               OR uses        LIKE ?
               OR regions     LIKE ?
            ORDER BY local_name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "sssssss", $q, $q, $q, $q, $q, $q, $q);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $plants = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $plants[] = formatPlant($row);
    }
    echo json_encode(["success" => true, "plants" => $plants]);

// GET all plants (default)
} else {
    $sql    = "SELECT * FROM plants ORDER BY local_name ASC";
    $result = mysqli_query($conn, $sql);

    $plants = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $plants[] = formatPlant($row);
    }
    echo json_encode(["success" => true, "plants" => $plants]);
}

mysqli_close($conn);
?>