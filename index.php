<?php
// Set Timezone for consistent date/time handling
date_default_timezone_set('Europe/Amsterdam');

// --- Configuration Constants ---
define('LOCATIONS', [
    'Home' => '🏠 Home', 
    'Office' => '🏢 Office'
]);

define('MOODS', [
    '😀' => 'Happy', 
    '😄' => 'Very Happy', 
    '🥳' => 'Super!', 
    '😐' => 'Neutral', 
    '😕' => 'Down', 
    '😞' => 'Bad'
]);
// -------------------------------

// Check if Parsedown library exists
if (!file_exists('Parsedown.php')) {
    die("Error: Parsedown.php is missing. Please download it and place it in the same directory.");
}
require_once 'Parsedown.php';
$parsedown = new Parsedown();

$db = new PDO('sqlite:jrnl.db');
// Enable error mode for better debugging and error handling
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); 

// Create table if it doesn't exist, including the 'created_at' column
$db->exec("CREATE TABLE IF NOT EXISTS jrnl_entries (
    date TEXT PRIMARY KEY,
    location TEXT,
    activities TEXT,
    smiley TEXT,
    tags TEXT
)");

// Error message variable for user feedback
$error_message = '';

// --- NAVIGATION LOGIC ---
$view = $_GET['view'] ?? 'journal';
$onThisDay = isset($_GET['onthisday']);

// Calculate today's date and the URL for direct editing
$today = date('Y-m-d');
// The URL will look like: index.php?date=2025-11-06&action=edit
$editTodayUrl = 'index.php?edit=' . $today;


if ($view === 'stats') {
    // STATS VIEW LOGIC (Moved from stats.php)
    $totalEntries = $db->query("SELECT COUNT(*) FROM jrnl_entries")->fetchColumn();
    // Using safe, quoted SQL for text/emoji comparison
    $happyDays = $db->query("SELECT COUNT(*) FROM jrnl_entries WHERE smiley = '😀'")->fetchColumn();
    $homeDays = $db->query("SELECT COUNT(*) FROM jrnl_entries WHERE location = 'Home'")->fetchColumn();
    $officeDays = $db->query("SELECT COUNT(*) FROM jrnl_entries WHERE location = 'Office'")->fetchColumn();

    $firstEntry = $db->query("SELECT MIN(date) FROM jrnl_entries")->fetchColumn();
    $lastEntry = $db->query("SELECT MAX(date) FROM jrnl_entries")->fetchColumn();

    $totalWords = $db->query(" SELECT SUM(LENGTH(activities) - LENGTH(REPLACE(activities, ' ', '')) ) + COUNT(activities) FROM jrnl_entries WHERE activities != '' ") ->fetchColumn();
    
    // If the result is NULL (no entries), set it to 0
    if ($totalWords === false || $totalWords === null) {
        $totalWords = 0;
    }

    // Calculate Average Words Per Entry
    $averageWords = 0;
    if ($totalEntries > 0) {
        // Round to the nearest whole number for simplicity
        $averageWords = round($totalWords / $totalEntries);
    }

    $happyPercentage = $totalEntries > 0 ? round(($happyDays / $totalEntries) * 100, 1) : 0;

    // Calculate streak
    $currentStreak = 0;
    $longestStreak = 0;
    $tempStreak = 0;

    if ($totalEntries > 0) {
        $allDates = $db->query("SELECT date FROM jrnl_entries ORDER BY date DESC")->fetchAll(PDO::FETCH_COLUMN);

        $today = new DateTime(date('Y-m-d')); // Ensure time is reset for comparison
        $yesterday = new DateTime(date('Y-m-d'));
        $yesterday->modify('-1 day');

        $is_today_logged = (new DateTime($allDates[0]))->format('Y-m-d') === $today->format('Y-m-d');
        
        $dates_unique = array_unique($allDates); // Handle potential same-day multiple entries if future schema allows (though unlikely with date PK)
        $dates_sorted = array_values($dates_unique);
        
        // Find current streak
        if (in_array($today->format('Y-m-d'), $dates_sorted)) {
            $currentStreak = 1;
            $checkDate = $yesterday;
        } elseif (in_array($yesterday->format('Y-m-d'), $dates_sorted)) {
            $currentStreak = 1;
            $checkDate = (new DateTime($yesterday->format('Y-m-d')))->modify('-1 day');
        } else {
            $checkDate = new DateTime($allDates[0]); // Start checking from most recent entry
        }
        
        // Re-calculate streak more reliably
        $currentStreak = 0;
        $tempStreak = 0;
        $longestStreak = 0;
        
        $current_date = (new DateTime())->modify('+1 day'); // Start checking from tomorrow backwards
        
        foreach ($dates_sorted as $dateStr) {
            $entryDate = new DateTime($dateStr);
            
            // Calculate the difference in days between the current entry and the last checked date
            $diff = $current_date->diff($entryDate)->days;
            
            if ($diff === 1) {
                // Streak continues
                $tempStreak++;
                $current_date = $entryDate;
                
                // Only count as current streak if it includes today or yesterday
                if ($entryDate->format('Y-m-d') === $today->format('Y-m-d') || 
                    $entryDate->format('Y-m-d') === $yesterday->format('Y-m-d')) {
                        $currentStreak = $tempStreak;
                }
            } elseif ($diff > 1) {
                // Streak broken
                if ($tempStreak > $longestStreak) {
                    $longestStreak = $tempStreak;
                }
                $tempStreak = 1; // Reset streak to 1 for the current day
                $current_date = $entryDate;
            }
            
            // Update longest streak at every step
            if ($tempStreak > $longestStreak) {
                $longestStreak = $tempStreak;
            }
        }
        
        // Final update for current streak based on the most recent entries:
        $tempStreak = 0;
        $prevDate = null;
        foreach ($allDates as $dateStr) {
            $entryDate = new DateTime($dateStr);
            if ($prevDate) {
                $diff = $prevDate->diff($entryDate)->days;
                if ($diff === 1) {
                    $tempStreak++;
                } else {
                    break;
                }
            } else {
                // Check if the most recent entry is today or yesterday
                if ($entryDate->format('Y-m-d') === $today->format('Y-m-d') || 
                    $entryDate->format('Y-m-d') === $yesterday->format('Y-m-d')) {
                    $tempStreak = 1;
                } else {
                    $tempStreak = 0;
                    break;
                }
            }
            $prevDate = $entryDate;
        }
        $currentStreak = $tempStreak;

    }

    // Recent activity (last 7 days)
    $sevenDaysAgo = date('Y-m-d', strtotime('-7 days'));
    $recentEntries = $db->query("SELECT COUNT(*) FROM jrnl_entries WHERE date >= '$sevenDaysAgo'")->fetchColumn();

} else {
    // JOURNAL VIEW LOGIC (Existing logic)

    // Get last date for default value in new entry form
    $stmt = $db->query("SELECT MAX(date) as last_date FROM jrnl_entries");
    $lastDatabaseDate = $stmt->fetchColumn();

    // Handle edit/delete requests
    $editEntry = null;
    $editing_date = '';
    if (isset($_GET['edit'])) {
        $editing_date = $_GET['edit']; 
        $stmt = $db->prepare("SELECT * FROM jrnl_entries WHERE date = :date");
        $stmt->execute([':date' => $editing_date]);
        $editEntry = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (isset($_GET['delete'])) {
        $stmt = $db->prepare("DELETE FROM jrnl_entries WHERE date = :date");
        $stmt->execute([':date' => $_GET['delete']]);
        header("Location: index.php");
        exit();
    }

    // Handle form submission (Insert or Update)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $date = date('Y-m-d', strtotime($_POST['date']));
        $location = $_POST['location'];
        $activities = $_POST['activities'];
        $smiley = $_POST['smiley'];
        $tags = $_POST['tags'];
        
        $original_date = $_POST['original_date'] ?? $date;
        $is_editing = !empty($_POST['original_date']); 

        $checkStmt = $db->prepare("SELECT COUNT(*) FROM jrnl_entries WHERE date = :date");
        $checkStmt->execute([':date' => $date]);
        $exists = $checkStmt->fetchColumn() > 0;

        if ($is_editing) {
            // User is in EDIT mode
            if ($exists && $date !== $original_date) {
                $error_message = "❌ Error: You cannot save this entry. An entry already exists on $date.";
            } else {
                $stmt = $db->prepare("UPDATE jrnl_entries SET date = :new_date, location = :location, activities = :activities, smiley = :smiley, tags = :tags WHERE date = :original_date");
                $stmt->execute([
                    ':new_date' => $date,
                    ':location' => $location,
                    ':activities' => $activities,
                    ':smiley' => $smiley,
                    ':tags' => $tags,
                    ':original_date' => $original_date
                ]);
                header("Location: index.php");
                exit();
            }

        } elseif ($exists) {
            // User is in NEW entry mode, but the date already exists
            $error_message = "❌ Error: An entry already exists for date $date. Use the 'Edit' link to modify it.";

        } else {
            // INSERT: Add a new entry
            $stmt = $db->prepare("INSERT INTO jrnl_entries (date, location, activities, smiley, tags) VALUES (:date, :location, :activities, :smiley, :tags)");
            $stmt->execute([
                ':date' => $date,
                ':location' => $location,
                ':activities' => $activities,
                ':smiley' => $smiley,
                ':tags' => $tags
            ]);
            header("Location: index.php");
            exit();
        }
    }


    // Search, filter, and tag filtering logic
    $search = $_GET['search'] ?? '';
    $filterLocation = $_GET['location'] ?? '';
    $filterSmiley = $_GET['smiley'] ?? '';
    $filterTag = $_GET['tag'] ?? '';

    $sql = "SELECT * FROM jrnl_entries WHERE 1=1";
    $params = [];

    if ($search) {
        $sql .= " AND (activities LIKE :search OR date LIKE :search OR tags LIKE :search)";
        $params[':search'] = '%' . $search . '%';
    }
    if ($filterLocation) {
        $sql .= " AND location = :location";
        $params[':location'] = $filterLocation;
    }
    if ($filterSmiley) {
        $sql .= " AND smiley = :smiley";
        $params[':smiley'] = $filterSmiley;
    }
    if ($filterTag) {
        $sql .= " AND tags LIKE :tag";
        $params[':tag'] = '%' . $filterTag . '%';
    }

    $sql .= " ORDER BY date DESC";
    $query = $db->prepare($sql);
    $query->execute($params);
    $entries = $query->fetchAll(PDO::FETCH_ASSOC);

    // Find next date to be filled
    $nextDate = date('Y-m-d');
    if ($lastDatabaseDate) {
        $checkDate = new DateTime($lastDatabaseDate);
        $checkDate->modify('+1 day');
        $nextDate = $checkDate->format('Y-m-d');
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>jrnl - <?= $view === 'stats' ? 'Statistics' : 'Journal' ?></title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body {
            font-family: Tahoma, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #1e1e1e;
            color: #e0e0e0;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        h1 {
            text-align: center;
            color: #f0f0f0;
            margin-bottom: 10px;
        }
        .header-links {
            text-align: center;
            margin-bottom: 30px;
            display: flex;
            gap: 10px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .header-links a, .header-links button {
            padding: 8px 16px;
            background-color: #333;
            color: #4da6ff;
            text-decoration: none;
            border-radius: 5px;
            border: none;
            cursor: pointer;
            font-size: 0.9em;
        }
        .header-links a:hover, .header-links button:hover {
            background-color: #444;
        }

        /* Editor section */
        .editor-box {
            background-color: #2a2a2a;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
            border-left: 4px solid #4da6ff;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            color: #dcdcdc;
            font-weight: bold;
        }
        input[type="date"], input[type="text"], select, textarea {
            width: 100%;
            padding: 8px;
            background-color: #333;
            color: #e0e0e0;
            border: 1px solid #555;
            border-radius: 4px;
            font-size: 1em;
            box-sizing: border-box;
        }
        textarea {
            height: 250px; 
            font-family: 'Courier New', monospace;
            resize: vertical;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        button {
            padding: 10px 20px;
            background-color: #4da6ff;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1em;
        }
        button:hover {
            background-color: #3399ff;
        }
        .btn-secondary {
            background-color: #555;
        }
        .btn-secondary:hover {
            background-color: #666;
        }
        .error-box {
            background-color: #5c0000;
            color: white;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-weight: bold;
        }

        /* Entry display */
        .entry {
            background-color: #2a2a2a;
            padding: 20px;
            border-radius: 8px;
            /* margin-bottom: 20px; is handled by filter-box spacing fix */
            transition: background-color 0.2s;
            margin-bottom: 20px; /* Default spacing between entries */
        }
        .entry:hover {
            background-color: #313131; 
        }
        .entry-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .entry-header a { 
            text-decoration: none;
            color: inherit;
            flex-grow: 1; 
            display: flex; 
            align-items: center; 
        }
        .entry-date {
            font-size: 1.2em;
            font-weight: bold;
            color: #dcdcdc;
            margin-right: 15px; 
            white-space: nowrap; 
        }
        .entry-meta {
            display: flex;
            gap: 10px;
            align-items: center;
            font-size: 1.2em;
        }
        .entry-meta-details {
            font-size: 0.7em; 
            color: #888; 
            margin-left: 10px;
            line-height: 1.2;
            white-space: nowrap;
        }
        .entry-actions {
            display: flex;
            gap: 5px;
        }
        .entry-actions a {
            padding: 5px 10px;
            background-color: #333;
            color: #ff5252; 
            text-decoration: none;
            border-radius: 3px;
            font-size: 0.85em;
        }
        .entry-content {
            color: #bbbbbb;
            line-height: 1.6;
        }
        .tag {
            display: inline-block;
            padding: 4px 10px;
            background-color: #333;
            color: #ff9800;
            border-radius: 3px;
            font-size: 0.85em;
            text-decoration: none;
        }
        
        /* Filter box layout fix */
        .filter-box {
            background-color: #333;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 40px; /* VERHOOGDE MARGIN VOOR RUIMTE BOVEN EERSTE ENTRY */
        }
        .filter-box form {
            display: flex;
            gap: 10px;
            /* flex-wrap: wrap; <-- VERWIJDERD DIT */
            flex-wrap: nowrap; /* <-- Dwingt items om op 1 lijn te blijven */
            align-items: center;
            overflow-x: auto; /* Zorgt voor scrollen op extreem kleine schermen */
            padding-bottom: 5px; /* Voorkomt afsnijden op mobiel */
        }
        .filter-box input[type="text"], 
        .filter-box select {
            flex-grow: 1; /* Laat alle velden gelijkmatig groeien */
            min-width: 100px; /* Geef de velden een minimum breedte */
        }
        .filter-box button {
            flex-shrink: 0; /* Voorkomt dat knoppen kleiner worden dan nodig */
        }

        /* --- STATS CSS (Integrated) --- */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }
        .stat-box {
            background-color: #2a2a2a;
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid #4da6ff;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }
        .stat-label {
            font-size: 0.9em;
            color: #bbbbbb;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .stat-value {
            font-size: 2.5em;
            font-weight: bold;
            color: #4da6ff;
            line-height: 1;
        }
        .stat-sub {
            font-size: 0.9em;
            color: #999;
            margin-top: 5px;
        }
        /* ------------------------------- */

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            .entry-header {
                flex-direction: column;
                align-items: flex-start;
            }
             .entry-header a { 
                flex-direction: column;
                align-items: flex-start;
             }
             .entry-date {
                margin-right: 0;
                margin-bottom: 5px;
             }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>📔 jrnl </h1>

        <div class="header-links">
            <a href="index.php">📖 Journal</a>
            <a href="?onthisday=1">📅 On This Day</a>
            <a href="?view=stats">📊 Stats</a>
            <a href="<?= $editTodayUrl; ?>" class="nav-button">Today ✍️</a>
        </div>

        <?php if ($view === 'stats'): ?>
        
        <h2>📊 Statistics</h2>

        <div class="stats-grid">
            <div class="stat-box">
                <div class="stat-label">📝 Total Entries</div>
                <div class="stat-value"><?= $totalEntries ?></div>
            </div>

            <div class="stat-box">
                <div class="stat-label">🔥 Current Streak</div>
                <div class="stat-value"><?= $currentStreak ?></div>
                <div class="stat-sub"><?= $currentStreak === 1 ? 'day' : 'days' ?> in a row</div>
            </div>

            <div class="stat-box">
                <div class="stat-label">🏆 Longest Streak</div>
                <div class="stat-value"><?= $longestStreak ?></div>
                <div class="stat-sub"><?= $longestStreak === 1 ? 'day' : 'days' ?> in a row</div>
            </div>

            <div class="stat-box">
                <div class="stat-label">😀 Happy Days</div>
                <div class="stat-value"><?= $happyDays ?></div>
                <div class="stat-sub"><?= $happyPercentage ?>% of all days</div>
            </div>

            <div class="stat-box">
                <div class="stat-label">🏠 Home Days</div>
                <div class="stat-value"><?= $homeDays ?></div>
                <div class="stat-sub"><?= $totalEntries > 0 ? round(($homeDays / $totalEntries) * 100, 1) : 0 ?>% of days</div>
            </div>

            <div class="stat-box">
                <div class="stat-label">🏢 Office Days</div>
                <div class="stat-value"><?= $officeDays ?></div>
                <div class="stat-sub"><?= $totalEntries > 0 ? round(($officeDays / $totalEntries) * 100, 1) : 0 ?>% of days</div>
            </div>

            <div class="stat-box">
                <div class="stat-label">📅 Last 7 Days</div>
                <div class="stat-value"><?= $recentEntries ?></div>
                <div class="stat-sub">entries written</div>
            </div>

            <div class="stat-box">
                <div class="stat-label">✍️ Avg Words/Entry</div>
                <div class="stat-value"><?= number_format($averageWords); ?></div>
                <div class="stat-sub">per journal entry</div>
            </div>

            <div class="stat-box">
                <div class="stat-label">✍️ Total Logged Words</div>
                <div class="stat-value"><?= number_format($totalWords); ?></div>
                <div class="stat-sub">across all entries</div>
            </div>
            <?php if ($firstEntry && $lastEntry): ?>
            <div class="stat-box">
                <div class="stat-label">📆 Period</div>
                <div class="stat-value" style="font-size: 1.2em;">
                    <?php
                    $first = new DateTime($firstEntry);
                    $last = new DateTime($lastEntry);
                    $diff = $first->diff($last)->days;
                    echo $diff;
                    ?> Days
                </div>
                <div class="stat-sub">
                    <?= date('d-m-Y', strtotime($firstEntry)) ?><br>
                    to <?= date('d-m-Y', strtotime($lastEntry)) ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php elseif ($onThisDay): ?>
        <?php
        // On This Day - same day/month from previous years
        $today_month_day = date('m-d');
        // Secure query using prepared statements
        $onThisDayQuery = $db->prepare("SELECT * FROM jrnl_entries WHERE substr(date, 6, 5) = :today ORDER BY date DESC");
        $onThisDayQuery->execute([':today' => $today_month_day]);
        $onThisDayEntries = $onThisDayQuery->fetchAll(PDO::FETCH_ASSOC);
        ?>
        <div class="editor-box">
            <h2>📅 On This Day (<?= date('d F') ?>)</h2>
            <p><?= count($onThisDayEntries) ?> entries found on this day in previous years</p>
            <a href="index.php" style="color: #4da6ff; text-decoration: none;">← Back to journal</a>
        </div>

        <?php if (empty($onThisDayEntries)): ?>
            <p style="text-align: center; color: #999;">No entries found for this day in previous years.</p>
        <?php endif; ?>

        <?php foreach ($onThisDayEntries as $entry): ?>
            <div class="entry">
                <div class="entry-header">
                    <a href="?edit=<?= htmlspecialchars($entry['date']) ?>" style="text-decoration:none; color:inherit;">
                        <div class="entry-date"><?= date("l, d F Y", strtotime($entry['date'])) ?></div>
                        <div class="entry-meta">
                            <?= $entry['location'] === 'Home' ? '🏠' : ($entry['location'] === 'Office' ? '🏢' : '') ?>
                            <?= htmlspecialchars($entry['smiley']) ?>
                            <?php if (!empty($entry['created_at'])): ?>
                                <span class="entry-meta-details">
                                    (Created: <?= date("H:i, d F Y", strtotime($entry['created_at'])) ?>)
                                </span>
                            <?php endif; ?>
                        </div>
                    </a>
                    <div class="entry-actions">
                        <a href="?delete=<?= htmlspecialchars($entry['date']) ?>" class="delete" onclick="return confirm('Delete this entry?')">Delete</a>
                    </div>
                </div>

                <div class="entry-content">
                    <?= $parsedown->text($entry['activities']) ?>
                </div>

                <?php if ($entry['tags']): ?>
                <div class="entry-tags">
                    <?php foreach (array_map('trim', explode(',', $entry['tags'])) as $tag): ?>
                        <?php if ($tag): ?>
                            <a href="?tag=<?= urlencode(htmlspecialchars($tag)) ?>" class="tag">#<?= htmlspecialchars($tag) ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php else: ?>

        <div class="editor-box">
            <h2><?= $editEntry ? '✏️ Edit Entry' : '➕ New Entry' ?></h2>
            
            <?php if (!empty($error_message)): ?>
                <div class="error-box"><?= $error_message ?></div>
            <?php endif; ?>

            <form method="post">
                <?php if ($editEntry): ?>
                    <input type="hidden" name="original_date" value="<?= htmlspecialchars($editEntry['date']) ?>">
                <?php endif; ?>

                <div class="form-row">
                    <div class="form-group">
                        <label>Date</label>
                        <input type="date" name="date" value="<?= $editEntry ? htmlspecialchars($editEntry['date']) : $nextDate ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Location</label>
                        <select name="location">
                            <option value="" <?= (!$editEntry || $editEntry['location'] === '') ? 'selected' : '' ?>>-</option>
                            <?php foreach (LOCATIONS as $value => $label): ?>
                                <option value="<?= htmlspecialchars($value) ?>" <?= ($editEntry && $editEntry['location'] === $value) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Mood</label>
                        <select name="smiley">
                            <option value="" <?= (!$editEntry || $editEntry['smiley'] === '') ? 'selected' : '' ?>>-</option>
                            <?php foreach (MOODS as $value => $label): ?>
                                <option value="<?= htmlspecialchars($value) ?>" <?= ($editEntry && $editEntry['smiley'] === $value) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($value) ?> <?= htmlspecialchars($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tags <small style="font-weight: normal;">(comma separated)</small></label>
                        <input type="text" name="tags" placeholder="work, personal, travel" value="<?= $editEntry ? htmlspecialchars($editEntry['tags']) : '' ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Entry (Markdown supported)</label>
                    <textarea name="activities" required placeholder="What happened today?"><?= $editEntry ? htmlspecialchars($editEntry['activities']) : '' ?></textarea>
                </div>

                <div style="display: flex; gap: 10px;">
                    <button type="submit">💾 Save</button>
                    <?php if ($editEntry): ?>
                        <a href="index.php"><button type="button" class="btn-secondary">Cancel</button></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="filter-box">
            <form method="get">
                <input type="text" name="search" placeholder="Search..." value="<?= htmlspecialchars($search) ?>">
                <select name="location">
                    <option value="">All locations</option>
                    <?php foreach (LOCATIONS as $value => $label): ?>
                        <option value="<?= htmlspecialchars($value) ?>" <?= $filterLocation === $value ? 'selected' : '' ?>>
                            <?= htmlspecialchars($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="smiley">
                    <option value="">All moods</option>
                    <?php foreach (MOODS as $value => $label): ?>
                        <option value="<?= htmlspecialchars($value) ?>" <?= $filterSmiley === $value ? 'selected' : '' ?>>
                            <?= htmlspecialchars($value) ?> <?= htmlspecialchars($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">Filter</button>
                <a href="index.php"><button type="button" class="btn-secondary">Reset</button></a>
            </form>
            <?php if ($filterTag): ?>
                <p style="margin-top: 10px; color: #ff9800;">Filtering by tag: <strong><?= htmlspecialchars($filterTag) ?></strong></p>
            <?php endif; ?>
        </div>
        

        <?php if (empty($entries)): ?>
            <p style="text-align: center; color: #999;">No entries found.</p>
        <?php endif; ?>

        <?php foreach ($entries as $entry): ?>
            <div class="entry">
               <div class="entry-header">
                    <a class="entry-click"
                        href="?edit=<?= htmlspecialchars($entry['date']) ?>"
                        style="text-decoration:none; color:inherit;">
                        
                        <div class="entry-date"><?= date("l, d F Y", strtotime($entry['date'])) ?></div>
                        <div class="entry-meta">
                            <?= $entry['location'] === 'Home' ? '🏠' : ($entry['location'] === 'Office' ? '🏢' : '') ?>
                            <?= htmlspecialchars($entry['smiley']) ?>
                            <?php if (!empty($entry['created_at'])): ?>
                                <span class="entry-meta-details">
                                    (Created: <?= date("H:i, d F Y", strtotime($entry['created_at'])) ?>)
                                </span>
                            <?php endif; ?>
                        </div>
                    </a>
                    <div class="entry-actions">
                        <a href="?delete=<?= htmlspecialchars($entry['date']) ?>" class="delete" onclick="return confirm('Delete this entry?')">Delete</a>
                    </div>
                </div>

                <div class="entry-content">
                    <?= $parsedown->text($entry['activities']) ?>
                </div>

                <?php if ($entry['tags']): ?>
                <div class="entry-tags">
                    <?php foreach (array_map('trim', explode(',', $entry['tags'])) as $tag): ?>
                        <?php if ($tag): ?>
                            <a href="?tag=<?= urlencode(htmlspecialchars($tag)) ?>" class="tag">#<?= htmlspecialchars($tag) ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php endif; // end main views check ?>
    </div>
</body>
</html>
