<?php
// whatsapp.php - WhatsApp Session Integration Tab
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'config.php';

$message = '';
$error = '';

// Handle Reset/Disconnect Session request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'reset') {
        // Set status to Disconnected and set qr_code_text to 'RESET'
        // The backend server will detect this special text, destroy the current session,
        // delete auth_info_baileys folder, and restart the socket connection.
        $stmt = $conn->prepare("UPDATE whatsapp_settings SET session_status = 'Disconnected', qr_code_text = 'RESET' WHERE id = 1");
        if ($stmt->execute()) {
            $message = "Session reset command sent. The backend is restarting, please wait...";
        } else {
            $error = "Failed to reset session in database.";
        }
        $stmt->close();
    }
}

// Fetch WhatsApp connection status
$query = "SELECT session_status, qr_code_text, updated_at FROM whatsapp_settings WHERE id = 1 LIMIT 1";
$result = $conn->query($query);
$settings = $result->fetch_assoc();

$status = $settings ? $settings['session_status'] : 'Disconnected';
$qr_text = $settings ? $settings['qr_code_text'] : '';

// Map statuses to styling
$dot_color = 'bg-slate-400';
$status_text_color = 'text-slate-700';
$status_label = 'Disconnected';

if ($status === 'Connecting') {
    $dot_color = 'bg-amber-400 animate-pulse';
    $status_text_color = 'text-amber-700';
    $status_label = 'Connecting';
} elseif ($status === 'Connected') {
    $dot_color = 'bg-emerald-500 animate-pulse';
    $status_text_color = 'text-emerald-700';
    $status_label = 'Connected';
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WhatsApp Link - DocGreet</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- qrcode.js CDN -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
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
                    <a href="register.php" class="text-slate-500 hover:text-slate-700 inline-flex items-center px-1 pt-1 text-sm font-medium">Book Appointment</a>
                    <a href="whatsapp.php" class="border-b-2 border-teal-600 text-slate-900 inline-flex items-center px-1 pt-1 text-sm font-medium">WhatsApp Link</a>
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
            <a href="register.php" class="text-xs font-medium text-slate-500">Book App</a>
            <a href="whatsapp.php" class="text-xs font-medium text-teal-600 border-b-2 border-teal-600 pb-1">WhatsApp</a>
        </div>
    </div>

    <!-- Content -->
    <main class="flex-grow max-w-4xl w-full mx-auto py-12 px-4 sm:px-6 lg:px-8">
        <div class="bg-white rounded-xl border border-slate-200 shadow-md overflow-hidden">
            <!-- Header Banner -->
            <div class="bg-gradient-to-r from-teal-600 to-emerald-600 px-6 py-8 sm:px-10 text-white">
                <h1 class="text-2xl sm:text-3xl font-extrabold">WhatsApp Bot Integration</h1>
                <p class="mt-2 text-teal-100 text-sm">Link the clinic's WhatsApp account to automatically send booking confirmations, rescheduling links, and activate the interactive reply chatbot.</p>
            </div>

            <div class="p-6 sm:p-10 space-y-8">
                <!-- Status Row -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center p-6 bg-slate-50 rounded-xl border border-slate-200 gap-4">
                    <div class="flex items-center gap-4">
                        <span class="relative flex h-4 w-4">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75 <?php echo strpos($dot_color, 'bg-slate') !== false ? 'bg-slate-300' : (strpos($dot_color, 'bg-amber') !== false ? 'bg-amber-300' : 'bg-emerald-400'); ?>"></span>
                            <span class="relative inline-flex rounded-full h-4 w-4 <?php echo strtok($dot_color, ' '); ?>"></span>
                        </span>
                        <div>
                            <p class="text-xs text-slate-400 font-semibold uppercase tracking-wider">Connection Status</p>
                            <h2 class="text-xl font-bold <?php echo $status_text_color; ?>"><?php echo $status_label; ?></h2>
                        </div>
                    </div>
                    
                    <form action="whatsapp.php" method="POST">
                        <input type="hidden" name="action" value="reset">
                        <button type="submit" 
                            class="bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold py-2 px-4 rounded-lg shadow-sm text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2 transition"
                            onclick="return confirm('Are you sure you want to reset the WhatsApp session? This will log out the current device.');">
                            Reset & Link Device
                        </button>
                    </form>
                </div>

                <!-- Info alerts and QR container -->
                <?php if (!empty($message)): ?>
                    <div class="bg-teal-50 border border-teal-200 text-teal-800 p-4 rounded-lg text-sm">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="bg-rose-50 border border-rose-200 text-rose-700 p-4 rounded-lg text-sm">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-center">
                    <!-- Instruction Pane -->
                    <div class="space-y-4">
                        <h3 class="text-lg font-bold text-slate-900">How to Connect</h3>
                        <ol class="list-decimal list-inside text-sm text-slate-600 space-y-3">
                            <li>Open <span class="font-semibold">WhatsApp</span> on your phone.</li>
                            <li>Tap <span class="font-semibold">Menu</span> or <span class="font-semibold">Settings</span> and select <span class="font-semibold">Linked Devices</span>.</li>
                            <li>Tap <span class="font-semibold">Link a Device</span>.</li>
                            <li>Point your phone camera to the QR code displayed on this screen to scan it.</li>
                        </ol>
                        
                        <div class="pt-4 border-t border-slate-100 text-xs text-slate-400 space-y-1">
                            <p>• Make sure the backend daemon (`server.js`) is running.</p>
                            <p>• The connection status updates automatically within a few seconds after scanning.</p>
                            <p>• Do not close this tab until the connection shows "Connected".</p>
                        </div>
                    </div>

                    <!-- QR Code / Active Connection details -->
                    <div class="flex flex-col items-center justify-center">
                        <?php if ($status === 'Connected'): ?>
                            <div class="text-center p-8 bg-emerald-50 border border-emerald-200 rounded-xl max-w-sm">
                                <div class="bg-emerald-100 p-3 rounded-full border border-emerald-200 inline-block mb-4">
                                    <svg class="h-10 w-10 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                    </svg>
                                </div>
                                <h4 class="text-lg font-bold text-emerald-800">Connection Secured</h4>
                                <p class="text-xs text-emerald-600 mt-2 leading-relaxed">The chatbot is actively monitoring messages and the message queue is sending notifications every 5 seconds.</p>
                            </div>
                        <?php elseif ($status === 'Connecting' && !empty($qr_text) && $qr_text !== 'RESET'): ?>
                            <!-- QR code wrapping in emerald container -->
                            <div class="p-6 bg-white border-2 border-emerald-500 rounded-xl shadow-lg inline-block">
                                <div id="qrcode" class="flex justify-center items-center"></div>
                                <p class="text-center text-xs text-emerald-600 font-medium mt-4">Scan QR code using WhatsApp</p>
                            </div>
                            
                            <script>
                                var qrString = <?php echo json_encode($qr_text); ?>;
                                if (qrString) {
                                    new QRCode(document.getElementById("qrcode"), {
                                        text: qrString,
                                        width: 200,
                                        height: 200,
                                        colorDark : "#0f172a",
                                        colorLight : "#ffffff",
                                        correctLevel : QRCode.CorrectLevel.M
                                    });
                                }
                            </script>
                        <?php else: ?>
                            <div class="text-center p-8 bg-slate-50 border border-slate-200 rounded-xl max-w-sm w-full">
                                <div class="bg-slate-200 p-3 rounded-full inline-block mb-4">
                                    <svg class="h-10 w-10 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                </div>
                                <h4 class="text-base font-bold text-slate-700">Offline / Disconnected</h4>
                                <p class="text-xs text-slate-400 mt-2">Waiting for the backend WhatsApp server to spin up and load credentials.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Auto-refresh page every 5 seconds to get latest QR code or connection updates if not Connected -->
    <?php if ($status !== 'Connected'): ?>
    <script>
        setTimeout(function() {
            window.location.reload();
        }, 5000);
    </script>
    <?php endif; ?>
</body>
</html>
