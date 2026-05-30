<?php
// index.php - Main Clinic Receptionist Dashboard
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'config.php';

$active_tab = isset($_GET['tab']) ? sanitize($_GET['tab']) : 'dashboard';

// Fetch Today's metrics
$today = date('Y-m-d');
$metric_query = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'Attended' THEN 1 ELSE 0 END) as attended,
                    SUM(CASE WHEN status = 'Rescheduled' THEN 1 ELSE 0 END) as rescheduled,
                    SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled
                 FROM appointments
                 WHERE appointment_date = ?";
$stmt_metrics = $conn->prepare($metric_query);
$stmt_metrics->bind_param("s", $today);
$stmt_metrics->execute();
$metrics = $stmt_metrics->get_result()->fetch_assoc();
$stmt_metrics->close();

$total_today = $metrics['total'] ?? 0;
$attended_today = $metrics['attended'] ?? 0;
$rescheduled_today = $metrics['rescheduled'] ?? 0;
$cancelled_today = $metrics['cancelled'] ?? 0;

// Fetch data depending on active tab
$appointments = [];
$patients = [];
$search_query = '';

if ($active_tab === 'dashboard') {
    // Fetch today's appointments
    $app_query = "SELECT a.id as appointment_id, a.appointment_time, a.status, a.reschedule_token, p.name as patient_name, p.phone as patient_phone
                  FROM appointments a
                  JOIN patients p ON a.patient_id = p.id
                  WHERE a.appointment_date = ?
                  ORDER BY a.appointment_time ASC";
    $stmt_app = $conn->prepare($app_query);
    $stmt_app->bind_param("s", $today);
    $stmt_app->execute();
    $appointments = $stmt_app->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_app->close();
} elseif ($active_tab === 'patients') {
    $search_query = isset($_GET['search']) ? sanitize($_GET['search']) : '';
    
    if (!empty($search_query)) {
        $p_query = "SELECT p.id, p.name, p.phone, p.created_at, COUNT(a.id) as total_appointments 
                    FROM patients p 
                    LEFT JOIN appointments a ON p.id = a.patient_id
                    WHERE p.name LIKE ? OR p.phone LIKE ?
                    GROUP BY p.id
                    ORDER BY p.name ASC";
        $like_search = "%" . $search_query . "%";
        $stmt_p = $conn->prepare($p_query);
        $stmt_p->bind_param("ss", $like_search, $like_search);
        $stmt_p->execute();
        $patients = $stmt_p->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_p->close();
    } else {
        $p_query = "SELECT p.id, p.name, p.phone, p.created_at, COUNT(a.id) as total_appointments 
                    FROM patients p 
                    LEFT JOIN appointments a ON p.id = a.patient_id
                    GROUP BY p.id
                    ORDER BY p.name ASC";
        $patients = $conn->query($p_query)->fetch_all(MYSQLI_ASSOC);
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DocGreet - Receptionist Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="min-h-full flex flex-col">
    <!-- Navbar -->
    <header class="bg-white border-b border-slate-200 shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16 items-center">
                <div class="flex items-center gap-2">
                    <!-- Cross / Stethoscope SVG -->
                    <svg class="h-8 w-8 text-teal-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                    </svg>
                    <span class="text-xl font-bold text-teal-600">DocGreet</span>
                </div>
                <nav class="hidden md:flex space-x-8">
                    <a href="index.php?tab=dashboard" class="<?php echo $active_tab === 'dashboard' ? 'border-b-2 border-teal-600 text-slate-900' : 'text-slate-500 hover:text-slate-700'; ?> inline-flex items-center px-1 pt-1 text-sm font-medium">Dashboard</a>
                    <a href="index.php?tab=patients" class="<?php echo $active_tab === 'patients' ? 'border-b-2 border-teal-600 text-slate-900' : 'text-slate-500 hover:text-slate-700'; ?> inline-flex items-center px-1 pt-1 text-sm font-medium">Patients</a>
                    <a href="register.php" class="text-slate-500 hover:text-slate-700 inline-flex items-center px-1 pt-1 text-sm font-medium">Book Appointment</a>
                    <a href="whatsapp.php" class="text-slate-500 hover:text-slate-700 inline-flex items-center px-1 pt-1 text-sm font-medium">WhatsApp Link</a>
                </nav>
                <div class="flex items-center gap-4">
                    <span class="text-sm text-slate-500">Hi, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    <a href="logout.php" class="text-sm font-medium text-teal-600 hover:text-teal-700 transition">Logout</a>
                </div>
            </div>
        </div>
    </header>

    <!-- Mobile Nav Tabs -->
    <div class="border-b border-slate-200 bg-white md:hidden shadow-sm">
        <div class="flex justify-around py-2">
            <a href="index.php?tab=dashboard" class="text-xs font-medium <?php echo $active_tab === 'dashboard' ? 'text-teal-600 border-b-2 border-teal-600 pb-1' : 'text-slate-500'; ?>">Dashboard</a>
            <a href="index.php?tab=patients" class="text-xs font-medium <?php echo $active_tab === 'patients' ? 'text-teal-600 border-b-2 border-teal-600 pb-1' : 'text-slate-500'; ?>">Patients</a>
            <a href="register.php" class="text-xs font-medium text-slate-500">Book App</a>
            <a href="whatsapp.php" class="text-xs font-medium text-slate-500">WhatsApp</a>
        </div>
    </div>

    <!-- Main Container -->
    <main class="flex-grow max-w-7xl w-full mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <?php if ($active_tab === 'dashboard'): ?>
            <!-- 4-Column Metric Row -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- Total Card -->
                <div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm border-l-4 border-blue-500 flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Appointments Today</p>
                        <h3 id="metric-total" class="text-2xl font-bold text-slate-900 mt-1"><?php echo $total_today; ?></h3>
                    </div>
                    <div class="p-3 rounded-lg bg-blue-50 border border-blue-100">
                        <svg class="h-6 w-6 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </div>
                </div>

                <!-- Attended Card -->
                <div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm border-l-4 border-emerald-500 flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Attended</p>
                        <h3 id="metric-attended" class="text-2xl font-bold text-slate-900 mt-1"><?php echo $attended_today; ?></h3>
                    </div>
                    <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-100">
                        <svg class="h-6 w-6 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>

                <!-- Rescheduled Card -->
                <div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm border-l-4 border-amber-500 flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Rescheduled</p>
                        <h3 id="metric-rescheduled" class="text-2xl font-bold text-slate-900 mt-1"><?php echo $rescheduled_today; ?></h3>
                    </div>
                    <div class="p-3 rounded-lg bg-amber-50 border border-amber-100">
                        <svg class="h-6 w-6 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 1121.21 7.89H18" />
                        </svg>
                    </div>
                </div>

                <!-- Cancelled Card -->
                <div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm border-l-4 border-rose-500 flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Cancelled</p>
                        <h3 id="metric-cancelled" class="text-2xl font-bold text-slate-900 mt-1"><?php echo $cancelled_today; ?></h3>
                    </div>
                    <div class="p-3 rounded-lg bg-rose-50 border border-rose-100">
                        <svg class="h-6 w-6 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
            </div>

            <!-- Appointments Table Card -->
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Today's Appointment Schedule</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Manage daily statuses and patient check-ins.</p>
                    </div>
                    <a href="register.php" class="bg-teal-600 hover:bg-teal-700 text-white font-semibold text-sm py-2 px-4 rounded-lg shadow-sm transition">
                        + New Booking
                    </a>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm text-left">
                        <thead class="bg-slate-50 text-slate-700 uppercase font-semibold text-xs tracking-wider">
                            <tr>
                                <th scope="col" class="px-6 py-4">Time</th>
                                <th scope="col" class="px-6 py-4">Patient Name</th>
                                <th scope="col" class="px-6 py-4">Phone Number</th>
                                <th scope="col" class="px-6 py-4">Status</th>
                                <th scope="col" class="px-6 py-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white text-slate-600">
                            <?php if (empty($appointments)): ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center text-slate-400 font-medium">
                                        No appointments scheduled for today.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($appointments as $app): 
                                    $time = date("h:i A", strtotime($app['appointment_time']));
                                    $status = $app['status'];

                                    // Dynamic select styles based on initial status
                                    $select_class = 'bg-blue-50 text-blue-700 border-blue-200';
                                    if ($status === 'Attended') {
                                        $select_class = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                    } elseif ($status === 'Rescheduled') {
                                        $select_class = 'bg-amber-50 text-amber-700 border-amber-200';
                                    } elseif ($status === 'Cancelled') {
                                        $select_class = 'bg-rose-50 text-rose-700 border-rose-200';
                                    }
                                ?>
                                    <tr class="hover:bg-slate-50 transition duration-150">
                                        <td class="px-6 py-4 whitespace-nowrap font-medium text-slate-900"><?php echo $time; ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap font-semibold text-slate-900"><?php echo htmlspecialchars($app['patient_name']); ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap"><?php echo htmlspecialchars($app['patient_phone']); ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <!-- Styled Status Dropdown -->
                                            <select 
                                                class="status-dropdown block w-36 px-2.5 py-1 text-xs font-semibold rounded-full border focus:outline-none focus:ring-2 focus:ring-teal-500 transition cursor-pointer <?php echo $select_class; ?>"
                                                data-appointment-id="<?php echo $app['appointment_id']; ?>"
                                                onchange="updateStatus(this)">
                                                <option value="Scheduled" class="bg-white text-slate-700" <?php echo $status === 'Scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                                <option value="Attended" class="bg-white text-slate-700" <?php echo $status === 'Attended' ? 'selected' : ''; ?>>Attended</option>
                                                <option value="Rescheduled" class="bg-white text-slate-700" <?php echo $status === 'Rescheduled' ? 'selected' : ''; ?>>Rescheduled</option>
                                                <option value="Cancelled" class="bg-white text-slate-700" <?php echo $status === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                            </select>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-teal-600 font-semibold hover:text-teal-700">
                                            <a href="reschedule.php?token=<?php echo urlencode($app['reschedule_token']); ?>" class="transition text-xs">
                                                Reschedule Link
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- AJAX Status updater script -->
            <script>
                function updateStatus(selectElement) {
                    const appointmentId = selectElement.getAttribute('data-appointment-id');
                    const newStatus = selectElement.value;
                    
                    // Style templates
                    const styles = {
                        'Scheduled': 'bg-blue-50 text-blue-700 border-blue-200',
                        'Attended': 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'Rescheduled': 'bg-amber-50 text-amber-700 border-amber-200',
                        'Cancelled': 'bg-rose-50 text-rose-700 border-rose-200'
                    };

                    // Send AJAX post request
                    const formData = new FormData();
                    formData.append('id', appointmentId);
                    formData.append('status', newStatus);

                    fetch('update_status.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Update style
                            selectElement.className = 'status-dropdown block w-36 px-2.5 py-1 text-xs font-semibold rounded-full border focus:outline-none focus:ring-2 focus:ring-teal-500 transition cursor-pointer ' + styles[newStatus];
                            
                            // Re-calculate and update metric counts in UI
                            updateUIMetrics();
                        } else {
                            alert('Error updating status: ' + data.error);
                            window.location.reload();
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('An error occurred. Please try again.');
                        window.location.reload();
                    });
                }

                function updateUIMetrics() {
                    const dropdowns = document.querySelectorAll('.status-dropdown');
                    let attended = 0;
                    let rescheduled = 0;
                    let cancelled = 0;
                    let total = dropdowns.length;

                    dropdowns.forEach(dropdown => {
                        if (dropdown.value === 'Attended') attended++;
                        else if (dropdown.value === 'Rescheduled') rescheduled++;
                        else if (dropdown.value === 'Cancelled') cancelled++;
                    });

                    document.getElementById('metric-total').textContent = total;
                    document.getElementById('metric-attended').textContent = attended;
                    document.getElementById('metric-rescheduled').textContent = rescheduled;
                    document.getElementById('metric-cancelled').textContent = cancelled;
                }
            </script>

        <?php elseif ($active_tab === 'patients'): ?>
            <!-- Patients Directory -->
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Patients Directory</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Comprehensive history of registered patients.</p>
                    </div>
                    
                    <form action="index.php" method="GET" class="flex w-full md:w-auto gap-2">
                        <input type="hidden" name="tab" value="patients">
                        <input type="text" name="search" placeholder="Search by name or phone..." 
                            value="<?php echo htmlspecialchars($search_query); ?>"
                            class="block w-full md:w-64 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-teal-500 focus:outline-none focus:ring-teal-500">
                        <button type="submit" class="bg-teal-600 hover:bg-teal-700 text-white font-semibold text-sm py-1.5 px-4 rounded-lg shadow-sm transition">
                            Search
                        </button>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm text-left">
                        <thead class="bg-slate-50 text-slate-700 uppercase font-semibold text-xs tracking-wider">
                            <tr>
                                <th scope="col" class="px-6 py-4">ID</th>
                                <th scope="col" class="px-6 py-4">Patient Name</th>
                                <th scope="col" class="px-6 py-4">Phone Number</th>
                                <th scope="col" class="px-6 py-4">Total Appointments</th>
                                <th scope="col" class="px-6 py-4">Date Registered</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white text-slate-600">
                            <?php if (empty($patients)): ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center text-slate-400 font-medium">
                                        No patients found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($patients as $p): ?>
                                    <tr class="hover:bg-slate-50 transition duration-150">
                                        <td class="px-6 py-4 whitespace-nowrap text-slate-400 font-semibold">#<?php echo $p['id']; ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap font-bold text-slate-900"><?php echo htmlspecialchars($p['name']); ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap"><?php echo htmlspecialchars($p['phone']); ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="bg-slate-100 text-slate-800 text-xs font-semibold px-2 py-0.5 rounded-full">
                                                <?php echo $p['total_appointments']; ?> bookings
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-slate-500">
                                            <?php echo date("d-M-Y h:i A", strtotime($p['created_at'])); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
