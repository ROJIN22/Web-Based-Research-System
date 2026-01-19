<?php
function sendAutomaticNotification($type, $data, $recipients) {
    global $conn;
    
    foreach ($recipients as $recipient) {
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message, data, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $message = generateNotificationMessage($type, $data);
        $title = generateNotificationTitle($type, $data);
        $stmt->bindParam(1, $recipient['id'], PDO::PARAM_INT);
        $stmt->bindParam(2, $type, PDO::PARAM_STR);
        $stmt->bindParam(3, $title, PDO::PARAM_STR);
        $stmt->bindParam(4, $message, PDO::PARAM_STR);
        $encoded_data = json_encode($data);
        $stmt->bindParam(5, $encoded_data, PDO::PARAM_STR);
        $stmt->execute();
    }
}

function generateNotificationTitle($type, $data) {
    switch($type) {
        case 'schedule':
            return "Defense Scheduled";
        case 'form':
            return "New Form Available";
        case 'grade':
            return "Grade Recorded";
        case 'minutes_submitted':
            return "Minutes Submitted";
        case 'document':
            return "Document Update";
        case 'defense':
            return "Defense Update";
        case 'system':
            return "System Notification";
        default:
            return "Notification";
    }
}

function generateNotificationMessage($type, $data) {
    switch($type) {
        case 'schedule':
            return "New defense schedule has been set for " . $data['date'] . " at " . $data['time'];
        case 'form':
            return "New form has been uploaded: " . $data['form_name'];
        case 'grade':
            return "New grade has been recorded for " . $data['research_title'];
        case 'minutes_submitted':
            return "Defense minutes have been submitted for your group by " . ($data['panelist_name'] ?? 'a panelist') . ".";
        default:
            return "New notification from the system";
    }
}

function sendNotification($user_id, $message, $role, $title = 'Notification') {
    global $conn;
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, created_at) VALUES (?, ?, ?, 'system', NOW())");
    $stmt->bindParam(1, $user_id, PDO::PARAM_INT);
    $stmt->bindParam(2, $title, PDO::PARAM_STR);
    $stmt->bindParam(3, $message, PDO::PARAM_STR);
    return $stmt->execute();
}

function notifyAllRoles($message, $related_id = null) {
    global $conn;
    
    // Get all users
    $stmt = $conn->prepare("SELECT id, role FROM users WHERE active = 1");
    $stmt->execute();
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach($result as $user) {
        sendNotification($user['id'], $message, $user['role']);
    }
}
?>