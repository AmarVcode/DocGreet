<?php
// register.php - Patient Registration & Booking Intake Panel
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'config.php';

$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_name = sanitize($_POST['name']);
    $phone = sanitize($_POST['phone']);
    $app_date = sanitize($_POST['appointment_date']);
    $app_time = sanitize($_POST['appointment_time']);

    // Basic validation
    if (!empty($patient_name) && !empty($phone) && !empty($app_date) && !empty($app_time)) {
        // Strip non-numeric characters from phone for WhatsApp compatibility, keeping leading digits if needed
        $clean_phone = preg_replace('/[^0-9]/', '', $phone);
        
        if (strlen($clean_phone) >= 10) {
            // Start transaction
            $conn->begin_transaction();
            try {
                // 1. Insert or get patient
                $stmt = $conn->prepare("INSERT INTO patients (name, phone) VALUES (?, ?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id), name=VALUES(name)");
                $stmt->bind_param("ss", $patient_name, $clean_phone);
                $stmt->execute();
                $patient_id = $conn->insert_id;
                
                if (!$patient_id) {
                    $stmt_p = $conn->prepare("SELECT id FROM patients WHERE phone = ?");
                    $stmt_p->bind_param("s", $clean_phone);
                    $stmt_p->execute();
                    $res_p = $stmt_p->get_result();
                    if ($p_data = $res_p->fetch_assoc()) {
                        $patient_id = $p_data['id'];
                    }
                    $stmt_p->close();
                }
                $stmt->close();

                // 2. Generate unique token
                $reschedule_token = bin2hex(random_bytes(16));

                // 3. Create appointment
                $stmt_app = $conn->prepare("INSERT INTO appointments (patient_id, appointment_date, appointment_time, status, reschedule_token) VALUES (?, ?, ?, 'Scheduled', ?)");
                $stmt_app->bind_param("isss", $patient_id, $app_date, $app_time, $reschedule_token);
                $stmt_app->execute();
                $stmt_app->close();

                // 4. Construct WhatsApp Message and Queue it
                $formatted_date = date("d-M-Y", strtotime($app_date));
                $formatted_time = date("h:i A", strtotime($app_time));
                
                // Formulate reschedule URL
                $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
                $reschedule_url = $protocol . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/reschedule.php?token=" . $reschedule_token;
                
                $message = "Hello {$patient_name},\n\nYour appointment at DocGreet Clinic has been scheduled successfully!\n\n📅 Date: {$formatted_date}\n⏰ Time: {$formatted_time}\n\nNeed to reschedule? You can pick a new slot here:\n{$reschedule_url}\n\nThank you,\nDocGreet Clinic";

                $stmt_msg = $conn->prepare("INSERT INTO message_queue (phone, message, status) VALUES (?, ?, 'Pending')");
                $stmt_msg->bind_param("ss", $clean_phone, $message);
                $stmt_msg->execute();
                $stmt_msg->close();

                $conn->commit();
                $success_msg = "Appointment scheduled successfully for {$patient_name}! Outbound confirmation message queued.";
            } catch (Exception $e) {
                $conn->rollback();
                $error_msg = "Error booking appointment: " . $e->getMessage();
            }
        } else {
            $error_msg = "Please enter a valid phone number with country code (e.g. 919876543210).";
        }
    } else {
        $error_msg = "Please fill in all fields.";
    }
}

// Fetch today's scheduled registrations for the right-hand timeline
$today = date('Y-m-d');
$query = "SELECT a.appointment_time, a.status, p.name, p.phone 
          FROM appointments a 
          JOIN patients p ON a.patient_id = p.id 
          WHERE a.appointment_date = ? 
          ORDER BY a.appointment_time ASC";
$stmt_today = $conn->prepare($query);
$stmt_today->bind_param("s", $today);
$stmt_today->execute();
$today_appointments = $stmt_today->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_today->close();
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Intake Panel - DocGreet</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="min-h-full flex flex-col">
    <!-- Navbar -->
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16 items-center">
                <div class="flex items-center gap-2">
                    <svg class="h-8 w-8 text-teal-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                    </svg>
                    <span class="text-xl font-bold text-teal-600">DocGreet</span>
                </div>
                <nav class="hidden md:flex space-x-8">
                    <a href="index.php?tab=dashboard" class="text-slate-500 hover:text-slate-700 inline-flex items-center px-1 pt-1 text-sm font-medium">Dashboard</a>
                    <a href="index.php?tab=patients" class="text-slate-500 hover:text-slate-700 inline-flex items-center px-1 pt-1 text-sm font-medium">Patients</a>
                    <a href="register.php" class="border-b-2 border-teal-600 text-slate-900 inline-flex items-center px-1 pt-1 text-sm font-medium">Book Appointment</a>
                    <a href="index.php?tab=whatsapp" class="text-slate-500 hover:text-slate-700 inline-flex items-center px-1 pt-1 text-sm font-medium">WhatsApp Link</a>
                </nav>
                <div class="flex items-center gap-4">
                    <span class="text-sm text-slate-500">Hi, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    <a href="logout.php" class="text-sm font-medium text-teal-600 hover:text-teal-700 transition">Logout</a>
                </div>
            </div>
        </div>
    </header>

    <!-- Mobile Nav Tabs -->
    <div class="border-b border-slate-200 bg-white md:hidden">
        <div class="flex justify-around py-2">
            <a href="index.php?tab=dashboard" class="text-xs font-medium text-slate-500">Dashboard</a>
            <a href="index.php?tab=patients" class="text-xs font-medium text-slate-500">Patients</a>
            <a href="register.php" class="text-xs font-medium text-teal-600 border-b-2 border-teal-600 pb-1">Book App</a>
            <a href="index.php?tab=whatsapp" class="text-xs font-medium text-slate-500">WhatsApp</a>
        </div>
    </div>

    <!-- Main Content Grid -->
    <main class="flex-grow max-w-7xl w-full mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
            <!-- Left Pane: Intake Form (7 Columns) -->
            <div class="lg:col-span-7">
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 sm:p-8">
                    <h2 class="text-2xl font-bold text-slate-900 mb-2">Patient Registration & Booking</h2>
                    <p class="text-sm text-slate-500 mb-6">Create a patient record and book an appointment slot instantly. Confirmation details will be queued for WhatsApp delivery.</p>
                    
                    <?php if (!empty($success_msg)): ?>
                        <div class="mb-6 bg-emerald-50 border border-emerald-200 text-emerald-700 p-4 rounded-lg text-sm flex items-start gap-2">
                            <svg class="h-5 w-5 text-emerald-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span><?php echo $success_msg; ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($error_msg)): ?>
                        <div class="mb-6 bg-rose-50 border border-rose-200 text-rose-700 p-4 rounded-lg text-sm flex items-start gap-2">
                            <svg class="h-5 w-5 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            <span><?php echo $error_msg; ?></span>
                        </div>
                    <?php endif; ?>

                    <form action="register.php" method="POST" class="space-y-6">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label for="name" class="block text-sm font-medium text-slate-700">Patient Full Name</label>
                                <input type="text" name="name" id="name" required
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 shadow-sm focus:border-teal-500 focus:outline-none focus:ring-teal-500 sm:text-sm"
                                    placeholder="e.g. John Doe">
                            </div>
                            <div>
                                <label for="phone" class="block text-sm font-medium text-slate-700">Phone Number (with Country Code)</label>
                                <input type="text" name="phone" id="phone" required
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 shadow-sm focus:border-teal-500 focus:outline-none focus:ring-teal-500 sm:text-sm"
                                    placeholder="e.g. 919876543210">
                                <p class="mt-1 text-xs text-slate-400">Do not include '+' or spaces (e.g. 91 for India, 1 for US/Canada).</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label for="appointment_date" class="block text-sm font-medium text-slate-700">Appointment Date</label>
                                <input type="date" name="appointment_date" id="appointment_date" required
                                    value="<?php echo date('Y-m-d'); ?>"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 shadow-sm focus:border-teal-500 focus:outline-none focus:ring-teal-500 sm:text-sm">
                            </div>
                            <div>
                                <label for="appointment_time" class="block text-sm font-medium text-slate-700">Appointment Time</label>
                                <input type="time" name="appointment_time" id="appointment_time" required
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 shadow-sm focus:border-teal-500 focus:outline-none focus:ring-teal-500 sm:text-sm">
                            </div>
                        </div>

                        <div class="pt-2">
                            <button type="submit"
                                class="w-full bg-teal-600 hover:bg-teal-700 text-white font-semibold py-3 px-4 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2 transition">
                                Confirm & Book Appointment
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Right Pane: Today's Scheduled Arrivals Timeline (5 Columns) -->
            <div class="lg:col-span-5">
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
                    <h3 class="text-lg font-bold text-slate-900 mb-1">Today's Scheduled Arrivals</h3>
                    <p class="text-xs text-slate-500 mb-6">Chronological timeline of bookings scheduled for today.</p>

                    <?php if (empty($today_appointments)): ?>
                        <div class="text-center py-12">
                            <svg class="mx-auto h-12 w-12 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <p class="mt-4 text-sm font-medium text-slate-500">No appointments scheduled today yet.</p>
                        </div>
                    <?php else: ?>
                        <!-- Timeline -->
                        <div class="flow-root">
                            <ul role="list" class="-mb-8">
                                <?php foreach ($today_appointments as $index => $app): 
                                    $time = date("h:i A", strtotime($app['appointment_time']));
                                    $status = $app['status'];
                                    
                                    // Custom colors for status badge
                                    $badge_class = 'bg-blue-50 text-blue-700 border-blue-200';
                                    if ($status === 'Attended') {
                                        $badge_class = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                    } elseif ($status === 'Rescheduled') {
                                        $badge_class = 'bg-amber-50 text-amber-700 border-amber-200';
                                    } elseif ($status === 'Cancelled') {
                                        $badge_class = 'bg-rose-50 text-rose-700 border-rose-200';
                                    }
                                ?>
                                    <li>
                                        <div class="relative pb-8">
                                            <!-- Line connecting items -->
                                            <?php if ($index !== count($today_appointments) - 1): ?>
                                                <span class="absolute top-4 left-4 -ml-px h-full w-0.5 bg-slate-200" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            
                                            <div class="relative flex space-x-3">
                                                <!-- Teal Checkmark Icon -->
                                                <div>
                                                    <span class="h-8 w-8 rounded-full bg-teal-50 border border-teal-200 flex items-center justify-center ring-8 ring-white">
                                                        <svg class="h-5 w-5 text-teal-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    </span>
                                                </div>
                                                <div class="flex-grow pt-1.5 flex justify-between items-start gap-4">
                                                    <div>
                                                        <p class="text-sm font-semibold text-slate-900"><?php echo htmlspecialchars($app['name']); ?></p>
                                                        <p class="text-xs text-slate-500 mt-0.5"><?php echo $time; ?> • <?php echo htmlspecialchars($app['phone']); ?></p>
                                                    </div>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold border <?php echo $badge_class; ?>">
                                                        <?php echo $status; ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
