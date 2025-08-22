<?php
// Debug mode toggle
$debugMode = true; // Set to true to enable debug output for troubleshooting, false to disable

// Error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set timezone for local time
date_default_timezone_set('America/New_York'); // EDT, UTC-4

// Get current UTC date and time (real-time)
$utcDateTime = new DateTime('now', new DateTimeZone('UTC'));
$localDateTime = clone $utcDateTime;
$localDateTime->setTimezone(new DateTimeZone('America/New_York'));
$utcDate = $utcDateTime->format('Y-m-d'); // e.g., 2025-07-30
$utcTime = $utcDateTime->format('H:i:s'); // e.g., 17:16:00

// Path to WSJT-X log file
$logFile = getenv('LOCALAPPDATA') . '\WSJT-X\wsjtx_log.adi';
$today = $utcDateTime->format('Ymd'); // Current UTC date in YYYYMMDD format (e.g., 20250730)
$potaEntries = [];
$nonPotaEntries = [];
$error = '';
$logContent = '';
$debugMessages = [];

// Function to parse ADI entry
function parseAdiEntry($line) {
    $entry = [];
    preg_match_all('/<([^:>]+):(\d+)(?::[^>]+)?>([^<]+)/i', $line, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        $entry[strtolower($match[1])] = trim($match[3]); // Case-insensitive field names, trim whitespace
    }
    return $entry;
}

// Read and process the log file
try {
    if (!file_exists($logFile)) {
        throw new Exception("Log file not found at: $logFile");
    }

    if (!is_readable($logFile)) {
        throw new Exception("Log file is not readable: $logFile");
    }

    // Read entire file content for display
    $logContent = file_get_contents($logFile);
    if ($logContent === false) {
        throw new Exception("Failed to read log file content: $logFile");
    }

    $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        throw new Exception("Failed to read log file: $logFile");
    }

    // Read from bottom up
    $lines = array_reverse($lines);
    $potaTempEntries = [];
    $nonPotaTempEntries = [];
    foreach ($lines as $line) {
        // Skip non-entry lines
        if (strpos($line, '<eor>') === false && strpos($line, '<EOR>') === false) {
            continue;
        }

        // Parse the entry
        $entry = parseAdiEntry($line);

        // Verify required fields
        if (!isset($entry['qso_date'], $entry['call'], $entry['band'], $entry['mode'], $entry['time_on'])) {
            if ($debugMode) {
                $debugMessages[] = "Skipping entry due to missing required fields: " . htmlspecialchars(substr($line, 0, 50)) . "...";
            }
            continue;
        }

        // Debug date comparison
        $qsoDate = trim($entry['qso_date']); // Ensure no whitespace
        if ($qsoDate !== $today) {
            if ($debugMode) {
                $debugMessages[] = "Date mismatch: Log date ($qsoDate) != Today ($today) for entry: " . htmlspecialchars(substr($line, 0, 50)) . "...";
            }
            continue;
        }

        // Determine if entry is POTA or non-POTA
        $isPota = stripos($line, 'pota') !== false;
        $targetArray = $isPota ? $potaTempEntries : $nonPotaTempEntries;

        // Store entry
        $callsign = strtoupper($entry['call']); // Normalize callsign to uppercase for grouping
        if (!isset($targetArray[$callsign])) {
            $targetArray[$callsign] = [
                'call' => $callsign,
                'bands' => [],
                'modes' => [],
                'utc_times' => [],
                'local_times' => [],
                'latest_time_on' => '000000', // Initialize for sorting non-POTA by latest time
                'count' => 0 // Track number of entries
            ];
        }
        $targetArray[$callsign]['bands'][] = $entry['band'];
        $targetArray[$callsign]['modes'][] = $entry['mode'];
        // Format UTC time from log (time_on is in UTC)
        $logUtcTime = substr($entry['time_on'], 0, 2) . ':' . substr($entry['time_on'], 2, 2) . ':' . substr($entry['time_on'], 4, 2);
        $targetArray[$callsign]['utc_times'][] = $logUtcTime;
        // Convert UTC time to local time (EDT, UTC-4)
        $localTime = (new DateTime($logUtcTime, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('America/New_York'))
            ->format('H:i:s');
        $targetArray[$callsign]['local_times'][] = $localTime;
        // Update latest time_on for sorting non-POTA entries
        if ($entry['time_on'] > $targetArray[$callsign]['latest_time_on']) {
            $targetArray[$callsign]['latest_time_on'] = $entry['time_on'];
        }
        $targetArray[$callsign]['count']++; // Increment entry count
        // Update the original array
        if ($isPota) {
            $potaTempEntries[$callsign] = $targetArray[$callsign];
        } else {
            $nonPotaTempEntries[$callsign] = $targetArray[$callsign];
        }
    }

    // Consolidate POTA entries
    foreach ($potaTempEntries as $callsign => $data) {
        $potaEntries[] = [
            'call' => $data['count'] > 1 ? $data['call'] . " ({$data['count']})" : $data['call'],
            'band' => implode(', ', array_unique($data['bands'])),
            'mode' => implode(', ', array_unique($data['modes'])),
            'utc_time' => implode(', ', $data['utc_times']),
            'local_time' => implode(', ', $data['local_times'])
        ];
    }

    // Consolidate non-POTA entries
    foreach ($nonPotaTempEntries as $callsign => $data) {
        $nonPotaEntries[] = [
            'call' => $data['count'] > 1 ? $data['call'] . " ({$data['count']})" : $data['call'],
            'band' => implode(', ', array_unique($data['bands'])),
            'mode' => implode(', ', array_unique($data['modes'])),
            'utc_time' => implode(', ', $data['utc_times']),
            'local_time' => implode(', ', $data['local_times']),
            'latest_time_on' => $data['latest_time_on'] // For sorting
        ];
    }

    // Sort POTA entries by callsign (alphanumerically, ascending)
    usort($potaEntries, function($a, $b) {
        return strcmp($a['call'], $b['call']);
    });

    // Sort non-POTA entries by latest time_on (descending, most recent first)
    usort($nonPotaEntries, function($a, $b) {
        return strcmp($b['latest_time_on'], $a['latest_time_on']); // Descending order
    });

    if ($debugMode && empty($potaEntries) && empty($nonPotaEntries) && empty($debugMessages)) {
        $debugMessages[] = "No entries found for today ($today).";
    }
} catch (Exception $e) {
    $error = "Error: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POTA Log Entries for <?php echo $utcDateTime->format('Y-m-d'); ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f0f7e4; /* Light green POTA-themed background */
            color: #333;
            margin: 0;
            padding: 20px;
        }
        h1, h2 {
            text-align: center;
            color: #2e7d32; /* Forest green */
        }
        .utc-info {
            text-align: center;
            margin: 10px;
            padding: 10px;
            background-color: #ffffff;
            border: 1px solid #a5d6a7;
            border-radius: 5px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            font-size: 14px;
            color: #2e7d32;
        }
        table {
            width: 80%;
            margin: 20px auto;
            border-collapse: collapse;
            background-color: #ffffff;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        th, td {
            padding: 12px;
            text-align: left;
            border: 1px solid #a5d6a7; /* Light green border */
        }
        th {
            background-color: #388e3c; /* Darker green header */
            color: white;
        }
        tr:nth-child(even) {
            background-color: #e8f5e9; /* Very light green for alternating rows */
        }
        tr:hover {
            background-color: #c8e6c9; /* Hover effect */
        }
        .refresh-btn, .toggle-btn {
            display: block;
            margin: 20px auto;
            padding: 10px 20px;
            background-color: #2e7d32;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
        }
        .refresh-btn:hover, .toggle-btn:hover {
            background-color: #1b5e20;
        }
        .error {
            text-align: center;
            margin: 20px;
            color: #d32f2f;
        }
        .log-filepath {
            text-align: center;
            margin: 10px;
            font-size: 14px;
            color: #2e7d32;
        }
        .log-content, .debug-content {
            width: 80%;
            margin: 20px auto;
            background-color: #ffffff;
            padding: 15px;
            border: 1px solid #a5d6a7;
            border-radius: 5px;
            display: none;
            overflow-x: auto;
        }
        .log-content pre, .debug-content pre {
            margin: 0;
            font-size: 12px;
            white-space: pre-wrap;
        }
        .log-content.show, .debug-content.show {
            display: block;
        }
    </style>
    <script>
        function toggleLogContent() {
            const logContent = document.getElementById('logContent');
            const toggleButton = document.getElementById('toggleLogButton');
            logContent.classList.toggle('show');
            toggleButton.textContent = logContent.classList.contains('show') ? 'Hide Log File Content' : 'Show Log File Content';
        }
        function toggleDebugContent() {
            const debugContent = document.getElementById('debugContent');
            const toggleButton = document.getElementById('toggleDebugButton');
            debugContent.classList.toggle('show');
            toggleButton.textContent = debugContent.classList.contains('show') ? 'Hide Debug Information' : 'Show Debug Information';
        }
    </script>
</head>
<body>
    <h1>POTA Log Entries for <?php echo $utcDateTime->format('Y-m-d'); ?></h1>

    <div class="utc-info">
        Current UTC Date: <?php echo htmlspecialchars($utcDate); ?> | Current UTC Time: <?php echo htmlspecialchars($utcTime); ?>
    </div>

    <p class="log-filepath">Log File Path: <?php echo htmlspecialchars($logFile); ?></p>

    <?php if ($error): ?>
        <p class="error"><?php echo htmlspecialchars($error); ?></p>
    <?php else: ?>
        <h2>POTA Entries</h2>
        <?php if (empty($potaEntries)): ?>
            <p class="error">No POTA entries found for today (<?php echo $today; ?>).</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Callsign</th>
                        <th>Band</th>
                        <th>Mode</th>
                        <th>My Time</th>
                        <th>UTC Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($potaEntries as $entry): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($entry['call']); ?></td>
                            <td><?php echo htmlspecialchars($entry['band']); ?></td>
                            <td><?php echo htmlspecialchars($entry['mode']); ?></td>
                            <td><?php echo htmlspecialchars($entry['local_time']); ?></td>
                            <td><?php echo htmlspecialchars($entry['utc_time']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2>Non-POTA Entries</h2>
        <?php if (empty($nonPotaEntries)): ?>
            <p class="error">No non-POTA entries found for today (<?php echo $today; ?>).</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Callsign</th>
                        <th>Band</th>
                        <th>Mode</th>
                        <th>My Time</th>
                        <th>UTC Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($nonPotaEntries as $entry): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($entry['call']); ?></td>
                            <td><?php echo htmlspecialchars($entry['band']); ?></td>
                            <td><?php echo htmlspecialchars($entry['mode']); ?></td>
                            <td><?php echo htmlspecialchars($entry['local_time']); ?></td>
                            <td><?php echo htmlspecialchars($entry['utc_time']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>

    <button class="refresh-btn" onclick="window.location.reload();">Refresh</button>

    <button class="toggle-btn" id="toggleLogButton" onclick="toggleLogContent();">Show Log File Content</button>
    <div class="log-content" id="logContent">
        <pre><?php echo htmlspecialchars($logContent); ?></pre>
    </div>

    <?php if ($debugMode && !empty($debugMessages)): ?>
        <button class="toggle-btn" id="toggleDebugButton" onclick="toggleDebugContent();">Show Debug Information</button>
        <div class="debug-content" id="debugContent">
            <pre><?php foreach ($debugMessages as $msg): ?>
<?php echo htmlspecialchars($msg) . "\n"; ?>
<?php endforeach; ?></pre>
        </div>
    <?php endif; ?>
</body>
</html>