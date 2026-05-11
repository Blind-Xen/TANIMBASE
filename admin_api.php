<?php
// ══════════════════════════════════════════════
// admin_api.php — TanimBase Admin API
// Handles POST requests from admin.html
//
// All actions now use $_POST and $_FILES.
// No action reads from php://input (JSON body).
//
// Actions:
//   ?action=add    → insert new plant (with optional image)
//   ?action=update → update existing plant (with optional new image)
//   ?action=delete → delete plant by id (also deletes image file)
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

    $file     = $_FILES[$fileKey];
    $allowed  = ["image/jpeg", "image/png", "image/webp", "image/gif"];
    $maxSize  = 5 * 1024 * 1024; // 5MB limit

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

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $destination = $uploadDir . $filename;

    if (!move_uploaded_file($file["tmp_name"], $destination)) {
        return ["error" => "Failed to save the uploaded file."];
    }

    return $filename;
}

// ── DELETE OLD IMAGE FILE ──
function deleteImageFile($filename) {
    if (!$filename) return;
    $path = "uploads/plants/" . $filename;
    if (file_exists($path)) {
        unlink($path);
    }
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
                height, lifespan, flower_color, harvest_time,
                image
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "ssssssssssssssssssss",
        $_POST["local_name"],
        $_POST["sci_name"],
        $_POST["family"],
        $_POST["also_known"],
        $_POST["emoji"],
        $_POST["tags"],
        $_POST["description"],
        $_POST["uses"],
        $_POST["care_water"],
        $_POST["care_light"],
        $_POST["care_soil"],
        $_POST["care_growth"],
        $_POST["care_difficulty"],
        $_POST["warnings"],
        $_POST["regions"],
        $_POST["height"],
        $_POST["lifespan"],
        $_POST["flower_color"],
        $_POST["harvest_time"],
        $imageName
    );

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(["success" => true, "id" => mysqli_insert_id($conn), "image" => $imageName]);
    } else {
        deleteImageFile($imageName);
        $err = mysqli_error($conn);
        // MySQL error 1062 = duplicate entry (unique constraint violation)
        if (mysqli_stmt_errno($stmt) === 1062) {
            $err = "A plant named \"{$_POST['local_name']}\" already exists.";
        }
        echo json_encode(["success" => false, "error" => $err]);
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
        $fetchResult = mysqli_stmt_get_result($fetchStmt);
        $oldRow      = mysqli_fetch_assoc($fetchResult);
        if ($oldRow && $oldRow["image"]) {
            deleteImageFile($oldRow["image"]);
        }
    }

    if ($newImage) {
        $sql = "UPDATE plants SET
                    local_name      = ?,
                    sci_name        = ?,
                    family          = ?,
                    also_known      = ?,
                    emoji           = ?,
                    tags            = ?,
                    description     = ?,
                    uses            = ?,
                    care_water      = ?,
                    care_light      = ?,
                    care_soil       = ?,
                    care_growth     = ?,
                    care_difficulty = ?,
                    warnings        = ?,
                    regions         = ?,
                    height          = ?,
                    lifespan        = ?,
                    flower_color    = ?,
                    harvest_time    = ?,
                    image           = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ssssssssssssssssssssi",
            $_POST["local_name"],
            $_POST["sci_name"],
            $_POST["family"],
            $_POST["also_known"],
            $_POST["emoji"],
            $_POST["tags"],
            $_POST["description"],
            $_POST["uses"],
            $_POST["care_water"],
            $_POST["care_light"],
            $_POST["care_soil"],
            $_POST["care_growth"],
            $_POST["care_difficulty"],
            $_POST["warnings"],
            $_POST["regions"],
            $_POST["height"],
            $_POST["lifespan"],
            $_POST["flower_color"],
            $_POST["harvest_time"],
            $newImage,
            $id
        );
    } else {
        $sql = "UPDATE plants SET
                    local_name      = ?,
                    sci_name        = ?,
                    family          = ?,
                    also_known      = ?,
                    emoji           = ?,
                    tags            = ?,
                    description     = ?,
                    uses            = ?,
                    care_water      = ?,
                    care_light      = ?,
                    care_soil       = ?,
                    care_growth     = ?,
                    care_difficulty = ?,
                    warnings        = ?,
                    regions         = ?,
                    height          = ?,
                    lifespan        = ?,
                    flower_color    = ?,
                    harvest_time    = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "sssssssssssssssssssi",
            $_POST["local_name"],
            $_POST["sci_name"],
            $_POST["family"],
            $_POST["also_known"],
            $_POST["emoji"],
            $_POST["tags"],
            $_POST["description"],
            $_POST["uses"],
            $_POST["care_water"],
            $_POST["care_light"],
            $_POST["care_soil"],
            $_POST["care_growth"],
            $_POST["care_difficulty"],
            $_POST["warnings"],
            $_POST["regions"],
            $_POST["height"],
            $_POST["lifespan"],
            $_POST["flower_color"],
            $_POST["harvest_time"],
            $id
        );
    }

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(["success" => true, "image" => $newImage]);
    } else {
        if ($newImage) deleteImageFile($newImage);
        echo json_encode(["success" => false, "error" => mysqli_error($conn)]);
    }

// ══════════════════════════════════════════════
// ACTION: DELETE PLANT
// ══════════════════════════════════════════════
} elseif ($action === "delete") {

    // FIX: read id from $_POST — JS now sends FormData, not a JSON body.
    // php://input is empty when enctype is multipart/form-data.
    $id = (int) ($_POST["id"] ?? 0);

    if (!$id) {
        echo json_encode(["success" => false, "error" => "Missing plant ID."]);
        exit;
    }

    $fetchStmt = mysqli_prepare($conn, "SELECT image FROM plants WHERE id = ?");
    mysqli_stmt_bind_param($fetchStmt, "i", $id);
    mysqli_stmt_execute($fetchStmt);
    $fetchResult = mysqli_stmt_get_result($fetchStmt);
    $row         = mysqli_fetch_assoc($fetchResult);

    $stmt = mysqli_prepare($conn, "DELETE FROM plants WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        if ($row && $row["image"]) {
            deleteImageFile($row["image"]);
        }
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "error" => mysqli_error($conn)]);
    }

} else {
    echo json_encode(["success" => false, "error" => "Unknown action."]);
}

mysqli_close($conn);
?>