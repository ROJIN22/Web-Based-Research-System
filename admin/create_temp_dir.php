<?php
// Create temp directory for Excel imports
$temp_dir = '../uploads/temp/';
if (!file_exists($temp_dir)) {
    mkdir($temp_dir, 0777, true);
    echo "Temp directory created successfully.";
} else {
    echo "Temp directory already exists.";
}
?>