<?php
// reschedule.php - Public Patient Rescheduling Portal (No login required)
require_once 'config.php';

$token = isset($_GET['token']) ? sanitize($_GET['token']) : '';
$appointment = null;
$error = '';
$success = '';

if (empty($token)) {
    $error = "Invalid or missing token. Please use the link sent to your phone.";
} else {
    // Fetch appointment and patient info
    $query = "SELECT a.id, a.appointment_date, a.appointment_time, a.status, p.name, p.phone 
              FROM appointments a 
              JOIN patients p ON a.patient_id = p.id 
              WHERE a.reschedule_token = ? LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $appointment = $result->fetch_assoc();
    $stmt->close();

    if (!$appointment) {
        $error = "Appointment not found or link has expired.";
    }
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $appointment) {
    $new_date = sanitize($_POST['appointment_date']);
    $new_time = sanitize($_POST['appointment_time']);

    if (!empty($new_date) && !empty($new_time)) {
        // Start transaction
        $conn->begin_transaction();
        try {
            // Update appointment
            $stmt_update = $conn->prepare("UPDATE appointments SET appointment_date = ?, appointment_time = ?, status = 'Rescheduled' WHERE id = ?");
            $stmt_update->bind_param("ssi", $new_date, $new_time, $appointment['id']);
            $stmt_update->execute();
            $stmt_update->close();

            // Queue a confirmation WhatsApp message
            $formatted_date = date("d-M-Y", strtotime($new_date));
            $formatted_time = date("h:i A", strtotime($new_time));
            $patient_name = $appointment['name'];
            $phone = $appointment['phone'];

            // Formulate current reschedule URL for future modifications if needed
            $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
            $reschedule_url = $protocol . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/reschedule.php?token=" . $token;

            $message = "Hello {$patient_name},\n\nYour appointment at DocGreet Clinic has been successfully RESCHEDULED.\n\n📅 New Date: {$formatted_date}\n⏰ New Time: {$formatted_time}\n\nNeed to change it again? Use the same link:\n{$reschedule_url}\n\nThank you,\nDocGreet Clinic";

            $stmt_msg = $conn->prepare("INSERT INTO message_queue (phone, message, status) VALUES (?, ?, 'Pending')");
            $stmt_msg->bind_param("ss", $phone, $message);
            $stmt_msg->execute();
            $stmt_msg->close();

            $conn->commit();
            $success = "Your appointment has been successfully rescheduled!";
            
            // Refresh appointment details to display updated info
            $appointment['appointment_date'] = $new_date;
            $appointment['appointment_time'] = $new_time;
            $appointment['status'] = 'Rescheduled';
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Error updating appointment: " . $e->getMessage();
        }
    } else {
        $error = "Please select both a valid date and time.";
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reschedule Appointment - DocGreet</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="h-full flex flex-col justify-center py-12 px-4 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
        <!-- Logo -->
        <div class="flex justify-center mb-4">
            <div class="bg-teal-50 p-3 rounded-full border border-teal-100 shadow-sm">
                <svg class="h-10 w-10 text-teal-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                </svg>
            </div>
        </div>
        <h2 class="text-center text-2xl font-extrabold text-slate-900">
            Reschedule Your Appointment at DocGreet
        </h2>
        <p class="mt-2 text-center text-sm text-slate-500">
            Please choose a new date and time below to modify your clinic slot.
        </p>
    </div>

    <div class="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
        <div class="bg-white py-8 px-4 border border-slate-200 shadow-md sm:rounded-xl sm:px-10">
            
            <?php if (!empty($success)): ?>
                <div class="text-center">
                    <div class="mx-auto flex items-center justify-center h-12 w-12 rounded-full bg-emerald-100 border border-emerald-200 mb-4">
                        <svg class="h-6 w-6 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900 mb-2">Slot Confirmed!</h3>
                    <p class="text-sm text-slate-600 leading-relaxed mb-6">
                        Your appointment has been rescheduled to:<br>
                        <span class="font-bold text-teal-600">
                            <?php echo date("d-M-Y", strtotime($appointment['appointment_date'])); ?> 
                            at <?php echo date("h:i A", strtotime($appointment['appointment_time'])); ?>
                        </span>.
                    </p>
                    <p class="text-xs text-slate-400">A confirmation message has been queued for delivery to your WhatsApp.</p>
                </div>
            <?php else: ?>
                
                <?php if (!empty($error)): ?>
                    <div class="mb-6 bg-rose-50 border border-rose-200 text-rose-700 p-4 rounded-lg text-sm flex items-start gap-2">
                        <svg class="h-5 w-5 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <span><?php echo $error; ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($appointment): ?>
                    <div class="mb-6 bg-slate-50 border border-slate-200 p-4 rounded-lg text-sm">
                        <div class="grid grid-cols-2 gap-2 text-slate-600">
                            <span class="font-medium text-slate-500">Patient:</span>
                            <span class="font-semibold text-slate-900"><?php echo htmlspecialchars($appointment['name']); ?></span>

                            <span class="font-medium text-slate-500">Current Slot:</span>
                            <span class="font-semibold text-slate-900">
                                <?php echo date("d-M-Y", strtotime($appointment['appointment_date'])); ?> 
                                at <?php echo date("h:i A", strtotime($appointment['appointment_time'])); ?>
                            </span>
                        </div>
                    </div>

                    <form class="space-y-6" action="reschedule.php?token=<?php echo urlencode($token); ?>" method="POST">
                        <div>
                            <label for="appointment_date" class="block text-sm font-medium text-slate-700">New Appointment Date</label>
                            <input type="date" name="appointment_date" id="appointment_date" required
                                value="<?php echo htmlspecialchars($appointment['appointment_date']); ?>"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 shadow-sm focus:border-teal-500 focus:outline-none focus:ring-teal-500 sm:text-sm">
                        </div>

                        <div>
                            <label for="appointment_time" class="block text-sm font-medium text-slate-700">New Appointment Time</label>
                            <input type="time" name="appointment_time" id="appointment_time" required
                                value="<?php echo htmlspecialchars(date('H:i', strtotime($appointment['appointment_time']))); ?>"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 shadow-sm focus:border-teal-500 focus:outline-none focus:ring-teal-500 sm:text-sm">
                        </div>

                        <div>
                            <button type="submit" 
                                class="w-full flex justify-center py-2.5 px-4 border border-transparent rounded-lg shadow-sm text-sm font-semibold text-white bg-teal-600 hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-teal-500 transition">
                                Confirm New Time
                            </button>
                        </div>
                    </form>
                <?php endif; ?>

            <?php endif; ?>

        </div>
    </div>
</body>
</html>
