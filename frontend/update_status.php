<?php
// update_status.php - AJAX Endpoint to update appointment status
session_start();

// Authentication validation
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized access.']);
    exit();
}

require_once 'config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appointment_id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $status = isset($_POST['status']) ? sanitize($_POST['status']) : '';

    $valid_statuses = ['Scheduled', 'Attended', 'Rescheduled', 'Cancelled'];

    if ($appointment_id > 0 && in_array($status, $valid_statuses)) {
        // Start transaction to update appointment and queue message if status changed
        $conn->begin_transaction();
        try {
            // Get patient info before update to construct a useful alert
            $query = "SELECT a.appointment_date, a.appointment_time, p.name, p.phone, a.status as old_status
                      FROM appointments a 
                      JOIN patients p ON a.patient_id = p.id 
                      WHERE a.id = ?";
            $stmt_info = $conn->prepare($query);
            $stmt_info->bind_param("i", $appointment_id);
            $stmt_info->execute();
            $appointment_info = $stmt_info->get_result()->fetch_assoc();
            $stmt_info->close();

            if ($appointment_info) {
                // Update status
                $stmt_update = $conn->prepare("UPDATE appointments SET status = ? WHERE id = ?");
                $stmt_update->bind_param("si", $status, $appointment_id);
                $stmt_update->execute();
                $stmt_update->close();

                // Queue confirmation message if status has transitioned
                if ($appointment_info['old_status'] !== $status) {
                    $patient_name = $appointment_info['name'];
                    $phone = $appointment_info['phone'];
                    $formatted_date = date("d-M-Y", strtotime($appointment_info['appointment_date']));
                    $formatted_time = date("h:i A", strtotime($appointment_info['appointment_time']));
                    
                    $msg_text = "";
                    if ($status === 'Attended') {
                        $msg_text = "Hello {$patient_name},\n\nThank you for visiting DocGreet Clinic today! We hope you had a comfortable experience.\n\nTake care,\nDocGreet Clinic";
                    } elseif ($status === 'Cancelled') {
                        $msg_text = "Hello {$patient_name},\n\nYour appointment at DocGreet Clinic scheduled for {$formatted_date} at {$formatted_time} has been cancelled.\n\nIf you need to book a new appointment, please call us.\n\nThank you,\nDocGreet Clinic";
                    }

                    if (!empty($msg_text)) {
                        $stmt_msg = $conn->prepare("INSERT INTO message_queue (phone, message, status) VALUES (?, ?, 'Pending')");
                        $stmt_msg->bind_param("ss", $phone, $msg_text);
                        $stmt_msg->execute();
                        $stmt_msg->close();
                    }
                }
            }

            $conn->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid parameters.']);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
}
?>
