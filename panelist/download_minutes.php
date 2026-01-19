<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (!isset($_GET['id'])) {
    header("Location: minutes.php");
    exit;
}

$minutes_id = $_GET['id'];

// Fetch minutes details
$stmt = $conn->prepare("
    SELECT m.*, ds.defense_date, ds.defense_type, ds.defense_time,
           rg.group_name, rg.research_title,
           GROUP_CONCAT(DISTINCT CONCAT(u.first_name, ' ', u.last_name)) as panel_members
    FROM minutes m
    INNER JOIN defense_schedules ds ON m.defense_id = ds.id
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    INNER JOIN users u ON pa.panelist_id = u.id
    WHERE m.id = ? AND pa.panelist_id = ?
    GROUP BY m.id
");
$stmt->execute([$minutes_id, $_SESSION['user_id']]);
$minute = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$minute) {
    header("Location: minutes.php");
    exit;
}

// Generate PDF content
require_once('../vendor/tecnickcom/tcpdf/tcpdf.php');

try {
    // Create new PDF document with proper error handling
    /** @var TCPDF $pdf */
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    
    
    // Set document information
    $pdf->SetCreator('TCPDF');
    $pdf->SetAuthor('Research System');
    $pdf->SetTitle('Defense Minutes - ' . $minute['group_name']);
    
    // Remove default header/footer
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    
    // Set default monospaced font
    $pdf->SetDefaultMonospacedFont('courier');
    
    // Set margins
    $pdf->SetMargins(15, 15, 15);
    
    // Set auto page breaks
    $pdf->SetAutoPageBreak(TRUE, 15);
    
    // Set image scale factor
    $pdf->setImageScale(1.25); // Set a default image scale ratio
    
    // Add a page
    $pdf->AddPage();
    
    // Set font
    $pdf->SetFont('helvetica', '', 12);
    
    // Add content
    $html = '<h1 style="text-align: center;">Defense Minutes</h1>';
    $html .= '<h2>' . htmlspecialchars($minute['group_name']) . '</h2>';
    $html .= '<p><strong>Research Title:</strong> ' . htmlspecialchars($minute['research_title']) . '</p>';
    $html .= '<p><strong>Defense Type:</strong> ' . htmlspecialchars($minute['defense_type']) . '</p>';
    $html .= '<p><strong>Date:</strong> ' . date('F j, Y', strtotime($minute['defense_date'])) . '</p>';
    $html .= '<p><strong>Time:</strong> ' . date('g:i A', strtotime($minute['start_time'])) . ' - ' . date('g:i A', strtotime($minute['end_time'])) . '</p>';
    $html .= '<p><strong>Venue:</strong> ' . htmlspecialchars($minute['venue']) . '</p>';
    $html .= '<p><strong>Panel Members:</strong> ' . htmlspecialchars($minute['panel_members']) . '</p>';
    
    $html .= '<h3>Notes</h3>';
    $html .= '<p>' . nl2br(htmlspecialchars($minute['notes'])) . '</p>';
    
    $html .= '<h3>Recommendations</h3>';
    $recommendations = explode("\n", $minute['recommendations']);
    $html .= '<ol>';
    foreach ($recommendations as $rec) {
        if (trim($rec)) {
            $html .= '<li>' . htmlspecialchars(trim($rec)) . '</li>';
        }
    }
    $html .= '</ol>';
    
    // Output the HTML content
    $pdf->writeHTML($html, true, false, true, false, '');
    
    // Close and output PDF document
    $pdf->Output('defense_minutes_' . $minute['group_name'] . '.pdf', 'D');
} catch (Exception $e) {
    // Log error and redirect
    error_log('PDF Generation Error: ' . $e->getMessage());
    header("Location: minutes.php?error=pdf");
    exit;
}