<?php
// ══════════════════════════════════════════════
// admin_api.php — TanimBase Admin API
// Handles POST requests from admin.html
//
// Actions:
//   ?action=add    → insert new plant + care guide
//   ?action=update → update existing plant + care guide
//   ?action=delete → delete plant (cascades to plant_care)
// ══════════════════════════════════════════════

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

require_once "db.php";

$action = $_GET["action"] ?? "";

if (!$action) {
    echo json_encode(["success" => false, "error" => "No action specified."]);
    exit;
}

// ── IMAGE UPLOAD HELPER ──
function handleImageUpload($fileKey = "image") {
    if (empty($_FILES[$fileKey]["name"])) return null;

    $file    = $_FILES[$fileKey];
    $allowed = ["image/jpeg", "image/png", "image/webp", "image/gif"];
    $maxSize = 5 * 1024 * 1024;

    if (!in_array($file["type"], $allowed)) {
        return ["error" => "Invalid file type. Only JPG, PNG, WEBP, and GIF are allowed."];
    }
    if ($file["size"] > $maxSize) {
        return ["error" => "File is too large. Maximum size is 5MB."];
    }

    $ext      = pathinfo($file["name"], PATHINFO_EXTENSION);
    $basename = pathinfo($file["name"], PATHINFO_FILENAME);
    $basename = preg_replace("/[^a-zA-Z0-9_-]/", "_", $basename);
    $filename = strtolower($basename) . "." . strtolower($ext);

    $uploadDir = "uploads/plants/";
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    if (!move_uploaded_file($file["tmp_name"], $uploadDir . $filename)) {
        return ["error" => "Failed to save the uploaded file."];
    }
    return $filename;
}

// ── DELETE IMAGE FILE ──
function deleteImageFile($filename) {
    if (!$filename) return;
    $path = "uploads/plants/" . $filename;
    if (file_exists($path)) unlink($path);
}

// ── SAVE CARE GUIDE HELPER ──
// Inserts or updates the plant_care row for a given plant_id
function saveCareGuide($conn, $plantId) {
    $planting    = $_POST["care_planting"]    ?? "";
    $watering    = $_POST["care_watering"]    ?? "";
    $pruning     = $_POST["care_pruning"]     ?? "";
    $fertilizing = $_POST["care_fertilizing"] ?? "";

    // Check if a care guide row already exists for this plant
    $check = mysqli_prepare($conn, "SELECT id FROM plant_care WHERE plant_id = ?");
    mysqli_stmt_bind_param($check, "i", $plantId);
    mysqli_stmt_execute($check);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));

    if ($exists) {
        // Update existing row
        $stmt = mysqli_prepare($conn,
            "UPDATE plant_care SET planting=?, watering=?, pruning=?, fertilizing=? WHERE plant_id=?"
        );
        mysqli_stmt_bind_param($stmt, "ssssi",
            $planting, $watering, $pruning, $fertilizing, $plantId
        );
    } else {
        // Insert new row
        $stmt = mysqli_prepare($conn,
            "INSERT INTO plant_care (plant_id, planting, watering, pruning, fertilizing) VALUES (?,?,?,?,?)"
        );
        mysqli_stmt_bind_param($stmt, "issss",
            $plantId, $planting, $watering, $pruning, $fertilizing
        );
    }
    mysqli_stmt_execute($stmt);
}

// ══════════════════════════════════════════════
// ACTION: ADD PLANT
// ══════════════════════════════════════════════
if ($action === "add") {

    $imageResult = handleImageUpload("image");
    if (is_array($imageResult) && isset($imageResult["error"])) {
        echo json_encode(["success" => false, "error" => $imageResult["error"]]);
        exit;
    }
    $imageName = $imageResult;

    $sql = "INSERT INTO plants (
                local_name, sci_name, family, also_known, emoji, tags,
                description, uses,
                care_water, care_light, care_soil, care_growth, care_difficulty,
                warnings, regions,
                height, lifespan, flower_color, harvest_time, image
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "ssssssssssssssssssss",
        $_POST["local_name"],   $_POST["sci_name"],
        $_POST["family"],       $_POST["also_known"],
        $_POST["emoji"],        $_POST["tags"],
        $_POST["description"],  $_POST["uses"],
        $_POST["care_water"],   $_POST["care_light"],
        $_POST["care_soil"],    $_POST["care_growth"],
        $_POST["care_difficulty"], $_POST["warnings"],
        $_POST["regions"],      $_POST["height"],
        $_POST["lifespan"],     $_POST["flower_color"],
        $_POST["harvest_time"], $imageName
    );

    if (mysqli_stmt_execute($stmt)) {
        $newId = mysqli_insert_id($conn);
        // Save care guide for the new plant
        saveCareGuide($conn, $newId);
        echo json_encode(["success" => true, "id" => $newId]);
    } else {
        deleteImageFile($imageName);
        echo json_encode(["success" => false, "error" => mysqli_error($conn)]);
    }

// ══════════════════════════════════════════════
// ACTION: UPDATE PLANT
// ══════════════════════════════════════════════
} elseif ($action === "update") {

    $id = (int) ($_POST["id"] ?? 0);
    if (!$id) {
        echo json_encode(["success" => false, "error" => "Missing plant ID."]);
        exit;
    }

    $imageResult = handleImageUpload("image");
    if (is_array($imageResult) && isset($imageResult["error"])) {
        echo json_encode(["success" => false, "error" => $imageResult["error"]]);
        exit;
    }
    $newImage = $imageResult;

    if ($newImage) {
        $fetchStmt = mysqli_prepare($conn, "SELECT image FROM plants WHERE id = ?");
        mysqli_stmt_bind_param($fetchStmt, "i", $id);
        mysqli_stmt_execute($fetchStmt);
        $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($fetchStmt));
        if ($oldRow && $oldRow["image"]) deleteImageFile($oldRow["image"]);
    }

    if ($newImage) {
        $sql = "UPDATE plants SET
                    local_name=?, sci_name=?, family=?, also_known=?, emoji=?, tags=?,
                    description=?, uses=?, care_water=?, care_light=?, care_soil=?,
                    care_growth=?, care_difficulty=?, warnings=?, regions=?,
                    height=?, lifespan=?, flower_color=?, harvest_time=?, image=?
                WHERE id=?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ssssssssssssssssssssi",
            $_POST["local_name"],   $_POST["sci_name"],
            $_POST["family"],       $_POST["also_known"],
            $_POST["emoji"],        $_POST["tags"],
            $_POST["description"],  $_POST["uses"],
            $_POST["care_water"],   $_POST["care_light"],
            $_POST["care_soil"],    $_POST["care_growth"],
            $_POST["care_difficulty"], $_POST["warnings"],
            $_POST["regions"],      $_POST["height"],
            $_POST["lifespan"],     $_POST["flower_color"],
            $_POST["harvest_time"], $newImage, $id
        );
    } else {
        $sql = "UPDATE plants SET
                    local_name=?, sci_name=?, family=?, also_known=?, emoji=?, tags=?,
                    description=?, uses=?, care_water=?, care_light=?, care_soil=?,
                    care_growth=?, care_difficulty=?, warnings=?, regions=?,
                    height=?, lifespan=?, flower_color=?, harvest_time=?
                WHERE id=?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "sssssssssssssssssssi",
            $_POST["local_name"],   $_POST["sci_name"],
            $_POST["family"],       $_POST["also_known"],
            $_POST["emoji"],        $_POST["tags"],
            $_POST["description"],  $_POST["uses"],
            $_POST["care_water"],   $_POST["care_light"],
            $_POST["care_soil"],    $_POST["care_growth"],
            $_POST["care_difficulty"], $_POST["warnings"],
            $_POST["regions"],      $_POST["height"],
            $_POST["lifespan"],     $_POST["flower_color"],
            $_POST["harvest_time"], $id
        );
    }

    if (mysqli_stmt_execute($stmt)) {
        // Save/update care guide
        saveCareGuide($conn, $id);
        echo json_encode(["success" => true]);
    } else {
        if ($newImage) deleteImageFile($newImage);
        echo json_encode(["success" => false, "error" => mysqli_error($conn)]);
    }

// ══════════════════════════════════════════════
// ACTION: DELETE PLANT
// ON DELETE CASCADE handles plant_care automatically
// ══════════════════════════════════════════════
} elseif ($action === "delete") {

    // Reads from $_POST because admin.js sends FormData (not JSON)
    $id = (int) ($_POST["id"] ?? 0);

    if (!$id) {
        echo json_encode(["success" => false, "error" => "Missing plant ID."]);
        exit;
    }

    // Get image filename before deleting
    $fetchStmt = mysqli_prepare($conn, "SELECT image FROM plants WHERE id = ?");
    mysqli_stmt_bind_param($fetchStmt, "i", $id);
    mysqli_stmt_execute($fetchStmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($fetchStmt));

    $stmt = mysqli_prepare($conn, "DELETE FROM plants WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        if ($row && $row["image"]) deleteImageFile($row["image"]);
        // plant_care row is deleted automatically via ON DELETE CASCADE
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "error" => mysqli_error($conn)]);
    }

} else {
    echo json_encode(["success" => false, "error" => "Unknown action."]);
}

mysqli_close($conn);
?>