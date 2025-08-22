# POTA Log Viewer

A PHP script to display POTA (Parks on the Air) entries from a WSJT-X log file (`wsjtx_log.adi`) for the current UTC date, with a web-based interface.

## Overview
This script parses the WSJT-X log file to extract POTA entries, filtering for the current UTC date (`YYYYMMDD`). It displays a table of callsigns, bands, modes, local time (EDT, UTC-4), and UTC time, with consolidated entries for multiple QSOs per callsign. The interface includes a refresh button, collapsible log content, and debug output for troubleshooting.

## Features
- Filters POTA entries (`<comment:4>pota`, case-insensitive) for the current UTC date.
- Displays real-time UTC date and time at the top.
- Converts log UTC times to EDT (UTC-4) for the "My Time" column.
- Sorts callsigns alphanumerically in ascending order.
- Consolidates multiple entries per callsign, showing entry count (e.g., `XX123 (2)`).
- Case-insensitive ADI field parsing.
- Collapsible log file content and debug output.
- Processes log entries from bottom up.
- POTA-themed table with refresh button and error handling.

## Requirements
- **PHP**: Version 7.4 or higher.
- **Web Server**: Apache, Nginx, or equivalent (e.g., XAMPP for Windows users).
- **Operating System**: Windows, Linux, or macOS.
- **WSJT-X Log File**: Located at `%LOCALAPPDATA%\WSJT-X\wsjtx_log.adi` (Windows) or equivalent path.

## Setup
1. Save the script as `pota_log.php` in your web server’s root directory (e.g., XAMPP’s `htdocs` for Windows users).
2. Ensure the WSJT-X log file is accessible at the specified path.
3. Set `$debugMode = true` in the script to troubleshoot issues; set to `false` for production.
4. Access the script via a browser (e.g., `http://localhost/pota_log.php`).

## Usage
- The page displays POTA entries for the current UTC date.
- Click "Refresh" to reload the page.
- Expand "Show Log File Content" to view the raw log.
- Expand "Show Debug Information" (if `$debugMode = true`) to troubleshoot issues like date mismatches or missing entries.

## Troubleshooting
- **No Results**: Check debug output for:
  - Date mismatches (e.g., `Log date (YYYYMMDD) != Today (YYYYMMDD)`).
  - Missing required fields or "pota" in log entries.
- Verify the log file path and permissions.
- Ensure `qso_date` and `time_on` are in UTC, with `<comment:4>pota` present.
- Test with a known `qso_date` by setting `$today = 'YYYYMMDD';`.

## Notes
- All log times (`qso_date`, `time_on`) are in UTC, except the "My Time" column (EDT, UTC-4).
- The current UTC time is derived from PHP’s real-time clock (`DateTime('now', 'UTC')`).
- For Windows users, XAMPP is recommended as an easy-to-use web server solution.

## License
MIT License. See [LICENSE](LICENSE) for details.