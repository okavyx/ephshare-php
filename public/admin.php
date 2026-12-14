<?php
// =============================================================================
// START: Main Controller Logic
// =============================================================================
// This section handles all the server-side processing before any HTML is sent
// to the browser. It handles authentication, session management, sorting,
// filtering, and preparing the data for display.
// =============================================================================
declare(strict_types=1);

// 1. Core Includes & Authentication
// -----------------------------------------------------------------------------
// Load helper functions (session start, CSRF, path validation).
require_once __DIR__ . '/../src/helpers.php';
// Load configuration (defines the admin filename constant).
require_once __DIR__ . '/../src/config.php';
// Stop execution immediately if the user is not logged in.
authenticateAdmin();

// The content root. Always 'public' in this edition. See helpers.php.
$space = requestSpace();

// The optional front page. Two values on purpose:
//   $frontPageRel   -- what the pointer CLAIMS, unvalidated.
//   $frontPageValid -- whether the home page is actually serving it.
// The difference between them is the "set but broken" state (target deleted,
// or renamed), which the banner below reports. Without both,
// that state is invisible and reads as "the feature is broken".
require_once __DIR__ . '/../src/frontpage.php';
$frontPageRel   = readFrontPagePointerPath();
$frontPageValid = activeFrontPage();


// 2. Session-based View Preferences
// -----------------------------------------------------------------------------
// Check if the user wants to see "special" folders (starting with _) or all folders.
// If these session variables aren't set, default them to 'true' (visible).
if (!isset($_SESSION['show_special_folders'])) {
    $_SESSION['show_special_folders'] = true;
}
$showSpecialFolders = $_SESSION['show_special_folders'];

if (!isset($_SESSION['show_all_folders'])) {
    $_SESSION['show_all_folders'] = true;
}
$showAllFolders = $_SESSION['show_all_folders'];

// --- NEW: Group by Type Toggle ---
// Check for a toggle request in the URL query parameters.
if (isset($_GET['toggle_grouping'])) {
    // Toggle the boolean session variable. The fallback here MUST match the
    // one used for $groupByType below: if they disagree, the very first click
    // on a fresh session computes the state you are already in and the toggle
    // looks broken.
    $_SESSION['group_by_type'] = !($_SESSION['group_by_type'] ?? false);

    // Redirect to remove the query param so refreshes don't toggle it again.
    $redirectDir = $_GET['dir'] ?? '';

    // --- FIX: Capture the current page so we don't reset to Page 1 ---
    $redirectPage = $_GET['page'] ?? 1;

    // Include the page parameter in the redirect header
    header('Location: /' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($redirectDir) . '&page=' . urlencode((string)$redirectPage) . '&space=' . urlencode($space));
    exit;
}
// Default OFF: files and folders sort together as one list. Turning it on
// pins folders to the top. Keep this fallback in step with the toggle above.
$groupByType = $_SESSION['group_by_type'] ?? false;


// 3. Path and Directory Validation
// -----------------------------------------------------------------------------
// Get the directory the user wants to view.
$dir = $_GET['dir'] ?? '';

// Validate that this path is safe and actually exists inside our 'uploads' sandbox.
$safeDir = validateAndResolvePath($dir, true, 'dir', $space);

// If the path is unsafe or invalid, redirect to the root with an error.
if ($safeDir === false) {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE . '?space=' . urlencode($space), "Invalid directory: " . htmlspecialchars($dir), "error");
}

// Flag to determine if we are currently at the very top level (root) of the uploads folder.
$isRoot = ($dir === '');


// 4. Sorting Parameters
// -----------------------------------------------------------------------------
// Determine how the user wants to sort the list (name, size, or date).
$validSorts = ['name', 'size', 'date'];
$sortColumn = isset($_GET['sort']) && in_array($_GET['sort'], $validSorts) ? $_GET['sort'] : 'name';

// Determine the sort order (ascending or descending).
$sortOrder = (isset($_GET['order']) && strtolower($_GET['order']) === 'desc') ? 'desc' : 'asc';

// Calculate the *next* sort order for the links (if currently asc, next click makes it desc).
$nextSortOrder = ($sortOrder === 'asc') ? 'desc' : 'asc';


// 5. Pagination Parameters
// -----------------------------------------------------------------------------
$itemsPerPage = 12; // Number of items to show per page.
// Get the current page number, ensuring it's at least 1.
$currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
// Calculate where in the list to start slicing items.
$offset = ($currentPage - 1) * $itemsPerPage;
// --- Directory Memory (Save current page state) ---
// Create the array if it doesn't exist
if (!isset($_SESSION['dir_history'])) {
    $_SESSION['dir_history'] = [];
}
// Save the current page number for the current directory
$_SESSION['dir_history'][$dir] = $currentPage;


// 6. Scan Directory and Separate Items (With Blocklist)
// -----------------------------------------------------------------------------
// Get all files and folders in the directory.
$items = scandir($safeDir);
$raw_folders = [];
$raw_files = [];

// --- CONFIG: Files and Folders to Hide ---
// Add any specific filenames you want to hide from the list.
$hidden_items = [
    FRONT_PAGE_POINTER_NAME, // the front-page pointer; also caught by the 'ini'
                             // extension rule below, kept here so removing that
                             // rule cannot suddenly expose it to a stray Delete
    '.DS_Store',
    '.git',
    '.gitignore',
    'Thumbs.db',
    'desktop.ini',
    '__MACOSX'
];

// Add any file extensions you want to hide.
$hidden_extensions = [
    'php', // Security: Always hide PHP files
    'log', // Optional: Hide log files
    'ini'  // Optional: Hide config files
];

foreach ($items as $item) {
    // 1. Skip the current (.) and parent (..) directory pointers.
    // Dotfiles (.htaccess and friends) are server config, never content.
    if ($item[0] === '.') continue;

    // 2. Skip items in the hidden list.
    if (in_array($item, $hidden_items)) continue;

    $fullPath = $safeDir . DIRECTORY_SEPARATOR . $item;

    // 3. Determine type and process
    if (is_dir($fullPath)) {
        $raw_folders[] = $item;
    } else {
        // Check file extension against blocklist before adding.
        $ext = strtolower(pathinfo($item, PATHINFO_EXTENSION));
        if (!in_array($ext, $hidden_extensions)) {
            $raw_files[] = $item;
        }
    }
}

// Calculate the TRUE total counts before any hiding/filtering happens.
// This ensures the "Total in directory" text is always accurate.
$totalFolders = count($raw_folders);
$totalFiles = count($raw_files);

// Create a copy of all folders for the "Move" dropdown menu.
// We sort this list so the dropdown is alphabetical.
$allDirectoryFolders = $raw_folders;
usort($allDirectoryFolders, function ($a, $b) use ($isRoot) {
    // Special logic to keep 'hidden' or underscore folders at the top.
    $isASpecial = (isset($a[0]) && $a[0] === '_') || ($isRoot && $a === 'hidden');
    $isBSpecial = (isset($b[0]) && $b[0] === '_') || ($isRoot && $b === 'hidden');

    if ($isASpecial && !$isBSpecial) return -1;
    if (!$isASpecial && $isBSpecial) return 1;
    return strcasecmp($a, $b);
});


// 7. Filter Folders Based on View Preferences
// -----------------------------------------------------------------------------
// Create a new list ($display_folders) containing only what the user is allowed to see.
$display_folders = [];
if ($showAllFolders) {
    foreach ($raw_folders as $folder) {
        $isSpecial = (isset($folder[0]) && $folder[0] === '_') || ($isRoot && $folder === 'hidden');
        // Only add if we are showing special folders OR if this specific folder isn't special.
        if ($showSpecialFolders || !$isSpecial) {
            $display_folders[] = $folder;
        }
    }
}
// Files are currently always shown (unless filtered by search, which is a separate page).
$display_files = $raw_files;


// 8. Sort Display Items (NEW LOGIC FOR GROUPING)
// -----------------------------------------------------------------------------

// Define a reusable sort function that works for both files and folders.
// This allows us to sort the merged list uniformly if "Group by Type" is disabled.
$sortFunction = function ($a, $b) use ($sortColumn, $sortOrder, $safeDir, $isRoot) {
    // Special handling: "Special Folders" always stay at top ONLY if sorting by Name.
    if ($sortColumn === 'name') {
        $isASpecial = (isset($a[0]) && $a[0] === '_') || ($isRoot && $a === 'hidden');
        $isBSpecial = (isset($b[0]) && $b[0] === '_') || ($isRoot && $b === 'hidden');

        if ($isASpecial && !$isBSpecial) return -1;
        if (!$isASpecial && $isBSpecial) return 1;
    }

    $pathA = $safeDir . DIRECTORY_SEPARATOR . $a;
    $pathB = $safeDir . DIRECTORY_SEPARATOR . $b;

    // Determine what value to compare based on the column clicked.
    switch ($sortColumn) {
        case 'size':
            $valA = filesize($pathA);
            $valB = filesize($pathB);
            break;
        case 'date':
            $valA = filemtime($pathA);
            $valB = filemtime($pathB);
            break;
        default: // 'name'
            // Use 'natural' comparison so "file2" comes before "file10".
            $cmp = strnatcasecmp($a, $b);
            return ($sortOrder === 'asc') ? $cmp : -$cmp;
    }

    // If values are equal, fallback to sorting by name.
    if ($valA == $valB) return 0;
    $cmp = ($valA < $valB) ? -1 : 1;
    return ($sortOrder === 'asc') ? $cmp : -$cmp;
};

if ($groupByType) {
    // MODE A: Grouped (Standard) - Sort separately, then merge.
    // This keeps Folders at the top and Files at the bottom.
    usort($display_folders, $sortFunction);
    usort($display_files, $sortFunction);
    $allItems = array_merge($display_folders, $display_files);
} else {
    // MODE B: Mixed - Merge first, then sort the whole pile.
    // This intermingles files and folders based on the sort criteria.
    $allItems = array_merge($display_folders, $display_files);
    usort($allItems, $sortFunction);
}


// 9. Merge, Paginate, and Finalize Item Lists
// -----------------------------------------------------------------------------
// $allItems is already prepared above based on the sorting mode.
$totalItems = count($allItems);
// Calculate how many pages we need.
$totalPages = ceil($totalItems / $itemsPerPage);
// Slice the array to get only the items for the current page.
$visibleItems = array_slice($allItems, $offset, $itemsPerPage);


// 9b. Build the Alphabetical Jump Index (Name sort only)
// -----------------------------------------------------------------------------
// When sorting by name, the numeric pager is replaced by an A-Z bar. For each
// letter we record the page that holds the FIRST ITEM whose name starts with
// that letter. The scan runs over $allItems (the exact ordered list pagination
// slices), so the page numbers line up perfectly. Anything that isn't A-Z
// (digits, symbols, non-Latin) falls into a single '#' bucket so nothing is
// unreachable.
//
// FOLDERS COUNT. They used to be skipped here on the theory that the bar
// "targets documents", which made a letter dead whenever the only thing under
// it was a folder -- a root holding the folder `jess` and no j-file showed J
// greyed out, so the one item you were looking for was the one item the bar
// denied. A row in the list is a jump target whatever it is; keep this loop
// and the per-row anchor below in step, or a letter will link to a page with
// no anchor on it.
$showAlphaBar = ($sortColumn === 'name');
$letterPages  = []; // e.g. ['O' => 10, 'P' => 10, '#' => 3]
if ($showAlphaBar) {
    foreach ($allItems as $index => $name) {
        $first  = mb_strtoupper(mb_substr($name, 0, 1));
        $bucket = ($first >= 'A' && $first <= 'Z') ? $first : '#';
        // First occurrence wins (list is already in display order).
        if (!isset($letterPages[$bucket])) {
            $letterPages[$bucket] = intdiv($index, $itemsPerPage) + 1;
        }
    }
}


// 10. Prepare Data for the View
// -----------------------------------------------------------------------------
// List of file extensions that show the "Edit" pencil icon.
$editableExtensions = ['html', 'htm', 'txt', 'md', 'css', 'js', 'json', 'xml', 'csv'];
// Flag to style special folders differently (yellow background).
$viewingSpecialDir = !empty($dir) && (isset(basename($dir)[0]) && basename($dir)[0] === '_');

// =============================================================================
// END: Main Controller Logic
// =============================================================================
?>

<?php
// =============================================================================
// START: HTML View
// =============================================================================
$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/../src/templates/header.php';
?>

<main class="dashboard">

  <!-- TOP BAR: search. -->
  <div class="section-block space-switcher" style="grid-column: 1 / -1;">
    <!-- Search: moved up from under the breadcrumb. Still scoped to the space
         you're currently in, via the hidden field. -->
    <form action="view.php" method="GET" class="search-bar">
        <input type="hidden" name="type" value="search">
        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
        <input type="text" name="q" placeholder="Search files..." aria-label="Search files" required>
        <button class="btn">Search</button>
    </form>
  </div>

  <!-- LEFT SIDEBAR: Action Forms -->
  <aside class="actions">

    <!-- VIEW CONTROLS -->
    <div class="section-block">
      <h2>View</h2>
      <!--
        All three read the same way: a fixed label plus a switch showing on or
        off. The labels deliberately never change on click. Previously two of
        them named the ACTION ("Hide Special Folders") while the third named the
        STATE ("View: Grouped"), which made it impossible to tell what was
        currently on. aria-checked is rendered server-side so the state is right
        before the script runs; footer.php keeps it in sync after that.
      -->
      <div class="view-controls">
        <!-- Grouping is a plain link (full page reload), the other two are AJAX,
             but all three present identically. -->
        <a href="/<?= ADMIN_DASHBOARD_FILE ?>?dir=<?= urlencode($dir) ?>&page=<?= $currentPage ?>&space=<?= urlencode($space) ?>&toggle_grouping=1"
           class="view-toggle"
           role="switch"
           aria-checked="<?= $groupByType ? 'true' : 'false' ?>">
          <span class="view-toggle-label">Group by type</span>
          <span class="view-toggle-switch" aria-hidden="true"></span>
        </a>

        <!-- JS Controlled (IDs must stay for footer.php script) -->
        <button type="button" id="toggleSpecialFoldersBtn" class="view-toggle"
                role="switch" aria-checked="<?= $showSpecialFolders ? 'true' : 'false' ?>">
          <span class="view-toggle-label">Show special folders</span>
          <span class="view-toggle-switch" aria-hidden="true"></span>
        </button>

        <button type="button" id="toggleAllFoldersBtn" class="view-toggle"
                role="switch" aria-checked="<?= $showAllFolders ? 'true' : 'false' ?>">
          <span class="view-toggle-label">Show all folders</span>
          <span class="view-toggle-switch" aria-hidden="true"></span>
        </button>
      </div>
    </div>

    <!-- CREATE FOLDER FORM -->
    <div class="section-block">
      <h2>Create New Folder</h2>
      <form action="action.php" method="POST" class="form-group">
        <?php csrfInput(); ?>
        <input type="hidden" name="action" value="create_folder">
        <!-- Smart Pagination: Pass current page to stay here after reload -->
        <input type="hidden" name="page" value="<?= $currentPage ?>">
        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
        <input type="text" name="folder_name" placeholder="Folder name" required>
        <input type="hidden" name="target_dir" value="<?php echo htmlspecialchars($dir); ?>">
        <button class="btn">Create Folder</button>
      </form>
    </div>

    <!-- CREATE FILE FORM -->
    <div class="section-block">
      <h2>Create Text File</h2>
      <form action="action.php" method="POST" class="form-group">
        <?php csrfInput(); ?>
        <input type="hidden" name="action" value="create_file">
        <input type="hidden" name="page" value="<?= $currentPage ?>">
        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
        <input type="text" name="base_file_name" placeholder="File name (no extension)" required>
        <select name="file_extension" required>
            <option value="html">.html</option>
            <option value="css">.css</option>
            <option value="js">.js</option>
            <option value="txt">.txt</option>
            <option value="md">.md</option>
            <option value="json">.json</option>
            <option value="xml">.xml</option>
            <option value="csv">.csv</option>
        </select>
        <textarea name="file_content" rows="4" placeholder="File content"></textarea>
        <input type="hidden" name="target_dir" value="<?php echo htmlspecialchars($dir); ?>">
        <button class="btn">Create File</button>
      </form>
    </div>

    <!-- UPLOAD FILE FORM -->
    <div class="section-block">
      <h2>Upload File</h2>
      <form action="action.php" method="POST" enctype="multipart/form-data" class="form-group">
        <?php csrfInput(); ?>
        <input type="hidden" name="action" value="upload_file">
        <input type="hidden" name="page" value="<?= $currentPage ?>">
        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
        <input type="file" name="uploaded_file" required>
        <input type="hidden" name="target_dir" value="<?php echo htmlspecialchars($dir); ?>">
        <button class="btn">Upload File</button>
      </form>
    </div>
  </aside>

  <!-- RIGHT CONTENT: File List -->
  <section class="listing">

    <!-- ROW 1: Breadcrumbs (Full Width) -->
    <div class="directory-header">
        <nav aria-label="breadcrumb" class="breadcrumb-nav">
            <ol class="breadcrumb-list">
                <?php
                if ($isRoot) {
                    echo '<li class="breadcrumb-item active" aria-current="page">Root</li>';
                } else {
                    echo '<li class="breadcrumb-item"><a href="/' . ADMIN_DASHBOARD_FILE . '?space=' . urlencode($space) . '">Root</a></li>';
                    $pathSegments = explode('/', $dir);
                    $currentPath = '';
                    foreach ($pathSegments as $i => $segment) {
                        $currentPath .= ($i > 0 ? '/' : '') . $segment;
                        if ($i === count($pathSegments) - 1) {
                            echo '<li class="breadcrumb-item active" aria-current="page">' . htmlspecialchars($segment) . '</li>';
                        } else {
                            echo '<li class="breadcrumb-item"><a href="/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($currentPath) . '&space=' . urlencode($space) . '">' . htmlspecialchars($segment) . '</a></li>';
                        }
                    }
                }
                ?>
            </ol>
        </nav>
    </div>

    <?php // Search used to sit here, under the breadcrumb. It now lives in the
          // top bar. ?>
    <?php displayFlashMessages(); ?>

    <?php
    /*
     * FRONT PAGE BANNER
     *
     * Shown in BOTH spaces whenever a pointer exists, so that what the public
     * apex is currently serving is never something you have to go looking for,
     * and so it can always be cleared from wherever you happen to be.
     *
     * The broken variant matters more than the healthy one: if the target has
     * been deleted the home page has silently reverted to
     * the 503 and nothing else on this screen would say so.
     */
    ?>
    <?php if ($frontPageRel !== null): ?>
      <div class="front-page-banner<?= $frontPageValid === null ? ' is-broken' : '' ?>">
        <span>
          <?php if ($frontPageValid !== null): ?>
            🏠 <strong>the home page</strong> is showing <code><?= htmlspecialchars($frontPageRel) ?></code>
          <?php else: ?>
            ⚠️ Front page is set to <code><?= htmlspecialchars($frontPageRel) ?></code>, but that file is
            missing or no longer HTML &mdash; <strong>the home page is showing the Service
            Unavailable page.</strong>
          <?php endif; ?>
        </span>
        <form action="action.php" method="POST" style="display:inline;"
              onsubmit="return confirm('Clear the front page? the home page goes back to the Service Unavailable page.');">
            <?php csrfInput(); ?>
            <input type="hidden" name="action" value="set_front_page">
            <input type="hidden" name="mode"   value="clear">
            <input type="hidden" name="space"  value="<?= htmlspecialchars($space) ?>">
            <input type="hidden" name="dir"    value="<?= htmlspecialchars($dir) ?>">
            <input type="hidden" name="page"   value="<?= $currentPage ?>">
            <button type="submit" class="btn btn-small">Clear</button>
        </form>
      </div>
    <?php endif; ?>

    <div class="sort-headers">
        <?php
        $baseSortLink = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($dir) . '&page=' . $currentPage . '&space=' . urlencode($space);
        // Helper to show up/down arrows next to the active sort column
        function sortIndicator($column, $currentSortColumn, $currentSortOrder) {
            if ($column === $currentSortColumn) { return ($currentSortOrder === 'asc') ? ' ▲' : ' ▼'; }
            return '';
        }
        ?>
        <span class="sort-link-container sort-name"><a href="<?= $baseSortLink ?>&sort=name&order=<?= ($sortColumn === 'name') ? $nextSortOrder : 'asc' ?>">Name<?= sortIndicator('name', $sortColumn, $sortOrder) ?></a></span>
        <span class="sort-link-container sort-size"><a href="<?= $baseSortLink ?>&sort=size&order=<?= ($sortColumn === 'size') ? $nextSortOrder : 'asc' ?>">Size<?= sortIndicator('size', $sortColumn, $sortOrder) ?></a></span>
        <span class="sort-link-container sort-date"><a href="<?= $baseSortLink ?>&sort=date&order=<?= ($sortColumn === 'date') ? $nextSortOrder : 'asc' ?>">Modified<?= sortIndicator('date', $sortColumn, $sortOrder) ?></a></span>
    </div>

    <!-- Item Counts (Visible vs Total) -->
    <div class="item-counts">
        <?php
            $countCurrentFolders = 0;
            $countCurrentFiles = 0;
            foreach ($visibleItems as $item) {
                is_dir($safeDir . DIRECTORY_SEPARATOR . $item) ? $countCurrentFolders++ : $countCurrentFiles++;
            }
        ?>
        Displaying <?= $countCurrentFolders ?> folder(s) and <?= $countCurrentFiles ?> file(s) on this page.
        (Total in directory: <?= $totalFolders ?> folders, <?= $totalFiles ?> files)
    </div>

    <!-- Main Item List Loop -->
    <ul class="item-list">
      <?php if (empty($visibleItems)): ?>
        <li class="item file-item"><div class="item-content">This directory is empty.</div></li>
      <?php endif; ?>

      <?php
      // Anchor targets for the A-Z bar. The first ROW of each letter ON THIS
      // PAGE -- folder or file -- gets id="alpha-<BUCKET>", so a letter link
      // can scroll to it even when the whole folder fits on one page and there
      // is nothing to paginate to. Without this the bar is useless in small
      // folders.
      $anchorEmitted = [];
      ?>
      <?php foreach ($visibleItems as $item):
          $itemAbsPath = $safeDir . DIRECTORY_SEPARATOR . $item;
          $is_dir = is_dir($itemAbsPath);

          // Same bucketing rule as the alpha index above -- keep the two in
          // step. Computed here, before the folder/file branch, so a folder
          // can be the anchor for its letter; it is the first row of a letter
          // that gets the id, whichever kind of row that is.
          $rowFirst  = mb_strtoupper(mb_substr($item, 0, 1));
          $rowBucket = ($rowFirst >= 'A' && $rowFirst <= 'Z') ? $rowFirst : '#';
          $rowAnchor = '';
          if ($showAlphaBar && !isset($anchorEmitted[$rowBucket])) {
              $anchorEmitted[$rowBucket] = true;
              // '#' is not valid in an id fragment; spell it out.
              $rowAnchor = ' id="alpha-' . ($rowBucket === '#' ? 'hash' : $rowBucket) . '"';
          }

          if ($is_dir) {
              // --- FOLDER ITEM ---
              $mtime = filemtime($itemAbsPath);
              $ts_full = date('Y-m-d H:i:s', $mtime);
              $ts_short = date('Y-m-d', $mtime);
              $folderLink = urlencode($dir ? "$dir/$item" : $item);
              $isSpecial = (isset($item[0]) && $item[0] === '_') || ($isRoot && $item === 'hidden');
              ?>
              <li<?= $rowAnchor ?> class="item folder-item <?php if ($isSpecial) echo 'special-folder'; ?>">
                <div class="item-content">
                  <span class="icon">📁</span>
                  <a href="/<?= ADMIN_DASHBOARD_FILE ?>?dir=<?= $folderLink ?>&space=<?= urlencode($space) ?>"><?= htmlspecialchars($item) ?></a>
                </div>
                <div class="item-meta">
                  <span class="filesize"></span>
                  <span class="timestamp" data-short-date="<?= $ts_short ?>"><?= $ts_full ?></span>
                  <div class="actions">
                    <a href="#" class="btn-icon rename-toggle" title="Rename">✏️</a>
                    <a href="#" class="btn-icon move-toggle" title="Move">📂</a>
                    <a href="download.php?type=archive_folder&folder=<?= urlencode($item) ?>&dir=<?= urlencode($dir) ?>&space=<?= urlencode($space) ?>" class="btn-icon" title="Download as ZIP">💾</a>



                    <!-- Delete Drawer Toggle -->
                    <a href="#" class="btn-icon delete-toggle" title="Delete Folder" onclick="event.preventDefault(); this.closest('.item').querySelector('.delete-form').style.display = (this.closest('.item').querySelector('.delete-form').style.display === 'block' ? 'none' : 'block');">🗑️</a>
                  </div>
                </div>

                <!-- DRAWER: Rename -->
                <form action="action.php" method="POST" class="rename-form" style="display:none;">
                    <div class="form-row">
                        <?php csrfInput(); ?>
                        <input type="hidden" name="action" value="rename_item">
                        <input type="hidden" name="page" value="<?= $currentPage ?>">
                        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="old_name" value="<?= htmlspecialchars($item) ?>">
                        <input type="hidden" name="target_dir" value="<?= htmlspecialchars($dir) ?>">
                        <input type="text" name="new_name" placeholder="New name" required>
                        <button type="submit" class="btn btn-small">Rename</button>
                    </div>
                </form>

                <!-- DRAWER: Move -->
                <form action="action.php" method="POST" class="move-form" style="display:none;">
                    <div class="form-row">
                        <?php csrfInput(); ?>
                        <input type="hidden" name="action" value="move_item">
                        <input type="hidden" name="page" value="<?= $currentPage ?>">
                        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="old_name" value="<?= htmlspecialchars($item) ?>">
                        <input type="hidden" name="target_dir" value="<?= htmlspecialchars($dir) ?>">
                        <select name="new_parent">
                            <option value="">(Move to Root)</option>
                            <?php foreach ($allDirectoryFolders as $target): if ($target === $item) continue; ?>
                                <option value="<?= htmlspecialchars(($dir ? $dir.'/' : '').$target) ?>"><?= htmlspecialchars($target) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-small">Move</button>
                    </div>
                </form>

                <!-- DRAWER: Delete (Recursive) -->
                <form action="action.php" method="POST" class="delete-form" style="display:none;">
                    <div class="form-row">
                        <?php csrfInput(); ?>
                        <input type="hidden" name="action" value="delete_folder">
                        <input type="hidden" name="page" value="<?= $currentPage ?>">
                        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="folder" value="<?= htmlspecialchars($item) ?>">
                        <input type="hidden" name="dir" value="<?= htmlspecialchars($dir) ?>">
                        <label class="checkbox-label">
                            <input type="checkbox" name="recursive" value="1"> Delete contents?
                        </label>
                        <button type="submit" class="btn btn-small" style="background-color: #dc3545; color: white;">Delete</button>
                    </div>
                </form>

              </li>
              <?php
          } else {
              // --- FILE ITEM ---
              $ext = strtolower(pathinfo($item, PATHINFO_EXTENSION));
              $fileSize = filesize($itemAbsPath);
              $mtime = filemtime($itemAbsPath);
              $ts_full = date('Y-m-d H:i:s', $mtime);
              $ts_short = date('Y-m-d', $mtime);
              $file_relative_path = $dir ? "$dir/$item" : $item;
              $baseViewUrl = "view.php?file=" . urlencode($file_relative_path) . "&page=" . $currentPage . "&space=" . urlencode($space);

              // Does this row currently hold the front-page slot? Compared
              // against the pointer's claim, not the validated one, so a row
              // whose file is broken still shows as the holder and can be
              // cleared from here.
              $isFrontPage = ($space === 'public' && $frontPageRel !== null && $frontPageRel === $file_relative_path);

          if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'svg'])) {
              $href = $baseViewUrl . "&type=image";
          } elseif (in_array($ext, ['html', 'htm'])) {
              // Opens the file at its public URL, where uploads/.htaccess
              // serves it sandboxed.
              $href = contentUrl($file_relative_path, $space);
          } else {
              $href = $baseViewUrl . "&type=file";
          }
              ?>
              <li<?= $rowAnchor ?> class="item file-item ext-<?= $ext ?> <?php if ($viewingSpecialDir) echo 'file-in-special-folder'; ?><?php if ($isFrontPage) echo ' front-page-row'; ?>">
                <div class="item-content">
                  <span class="icon"></span>
                  <a href="<?= $href ?>" <?php if (in_array($ext, ['html', 'htm'])) echo 'target="_blank"'; ?>><?= htmlspecialchars($item) ?></a>
                </div>
                <div class="item-meta">
                  <span class="filesize"><?= formatBytes($fileSize) ?></span>
                  <span class="timestamp" data-short-date="<?= $ts_short ?>"><?= $ts_full ?></span>
                  <div class="actions">

                    <?php if ($ext === 'zip'): ?>
                      <!-- Extract ZIP -->
                      <form action="action.php" method="POST" style="display: inline;" onsubmit="return confirm('Extract this archive?');">
                          <?php csrfInput(); ?>
                          <input type="hidden" name="action" value="extract_zip">
                          <input type="hidden" name="page" value="<?= $currentPage ?>">
                          <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                          <input type="hidden" name="file" value="<?= htmlspecialchars($item) ?>">
                          <input type="hidden" name="dir" value="<?= htmlspecialchars($dir) ?>">
                          <button type="submit" class="btn-icon" title="Extract">📦</button>
                      </form>
                    <?php endif; ?>

                    <?php if (in_array($ext, $editableExtensions)): ?>
                        <!--
                            EDIT BUTTON
                            Link to the editor view.
                            - file: The filename.
                            - dir: The current directory context.
                            - page: CRITICAL. We pass the current pagination page ($currentPage)
                                    so the editor knows where to send us back to if we cancel.
                        -->
                        <a href="view.php?type=edit&file=<?= urlencode($item) ?>&dir=<?= urlencode($dir) ?>&page=<?= $currentPage ?>&space=<?= urlencode($space) ?>" class="btn-icon" title="Edit">📝</a>
                    <?php endif; ?>

                    <?php if ($space === 'public'): ?>
                        <!-- Share Button -->
                        <a href="#" class="btn-icon share-btn" data-share-url="s.php?f=<?= urlencode($file_relative_path) ?>" title="Share">🔗</a>
                    <?php endif; ?>

                    <?php
                    /*
                     * SET AS FRONT PAGE (public HTML only)
                     *
                     * Public-space gate follows the Share button above: there is
                     * no such thing as a private front page, so the control does
                     * not exist here. That is presentation only -- the real
                     * refusal is in src/actions/set_front_page.php.
                     *
                     * The confirmation text is built server-side because it has
                     * to name whichever page currently holds the slot. There is
                     * no modal system in this app; native confirm() is the
                     * established pattern (see the Delete and Move forms below).
                     */
                    if ($space === 'public' && in_array($ext, ['html', 'htm'], true)):
                        if ($isFrontPage) {
                            $fpMode    = 'clear';
                            $fpConfirm = 'Remove this page from the home page ? The site goes back to the Service Unavailable page.';
                            $fpTitle   = 'Currently the front page -- click to remove';
                        } elseif ($frontPageRel !== null) {
                            $fpMode    = 'set';
                            $fpConfirm = 'the home page currently shows "' . $frontPageRel . '". Overwrite the front page with this one?';
                            $fpTitle   = 'Set as front page (overwrites ' . $frontPageRel . ')';
                        } else {
                            $fpMode    = 'set';
                            $fpConfirm = 'Show this page at the home page ?';
                            $fpTitle   = 'Set as front page';
                        }
                    ?>
                    <!--
                        NOTE the escaping on onsubmit, which differs from every
                        other confirm() on this page. Those all use a hardcoded
                        literal; this one interpolates a FILENAME, and a filename
                        containing an apostrophe would terminate the JS string and
                        break the form. json_encode emits a correctly quoted and
                        escaped JS string literal (including its own quotes, hence
                        none around the echo), and htmlspecialchars then makes it
                        safe inside the double-quoted attribute.
                    -->
                    <form action="action.php" method="POST" style="display: inline;"
                          onsubmit="return confirm(<?= htmlspecialchars(json_encode($fpConfirm, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>);">
                        <?php csrfInput(); ?>
                        <input type="hidden" name="action" value="set_front_page">
                        <input type="hidden" name="mode"   value="<?= $fpMode ?>">
                        <input type="hidden" name="space"  value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="file"   value="<?= htmlspecialchars($item) ?>">
                        <input type="hidden" name="dir"    value="<?= htmlspecialchars($dir) ?>">
                        <input type="hidden" name="page"   value="<?= $currentPage ?>">
                        <button type="submit" class="btn-icon <?= $isFrontPage ? 'is-front-page' : 'not-front-page' ?>"
                                title="<?= htmlspecialchars($fpTitle, ENT_QUOTES, 'UTF-8') ?>"><?= $isFrontPage ? '🏠' : '🏡' ?></button>
                    </form>
                    <?php endif; ?>

                    <!-- REMOVED: Download File Button -->

                    <a href="#" class="btn-icon rename-toggle" title="Rename">✏️</a>
                    <a href="#" class="btn-icon move-toggle" title="Move">📂</a>



                    <!-- Delete File (Direct) -->
                    <form action="action.php" method="POST" style="display: inline;" onsubmit="return confirm('Delete this file?');">
                        <?php csrfInput(); ?>
                        <input type="hidden" name="action" value="delete_file">
                        <input type="hidden" name="page" value="<?= $currentPage ?>">
                        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="file" value="<?= htmlspecialchars($item) ?>">
                        <input type="hidden" name="dir" value="<?= htmlspecialchars($dir) ?>">
                        <button type="submit" class="btn-icon" title="Delete">🗑️</button>
                    </form>
                  </div>
                </div>

                <!-- Rename Form (Drawer) -->
                <form action="action.php" method="POST" class="rename-form" style="display:none;">
                    <div class="form-row">
                        <?php csrfInput(); ?>
                        <input type="hidden" name="action" value="rename_item">
                        <input type="hidden" name="page" value="<?= $currentPage ?>">
                        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="old_name" value="<?= htmlspecialchars($item) ?>">
                        <input type="hidden" name="target_dir" value="<?= htmlspecialchars($dir) ?>">
                        <input type="text" name="new_name" placeholder="New name" required>
                        <button type="submit" class="btn btn-small">Rename</button>
                    </div>
                </form>

                <!-- Move Form (Drawer) -->
                <form action="action.php" method="POST" class="move-form" style="display:none;">
                    <div class="form-row">
                        <?php csrfInput(); ?>
                        <input type="hidden" name="action" value="move_item">
                        <input type="hidden" name="page" value="<?= $currentPage ?>">
                        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="old_name" value="<?= htmlspecialchars($item) ?>">
                        <input type="hidden" name="target_dir" value="<?= htmlspecialchars($dir) ?>">
                        <select name="new_parent">
                            <option value="">(Move to Root)</option>
                            <?php foreach ($allDirectoryFolders as $target): ?>
                                <option value="<?= htmlspecialchars(($dir ? $dir.'/' : '').$target) ?>"><?= htmlspecialchars($target) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-small">Move</button>
                    </div>
                </form>
              </li>
              <?php
          }
      endforeach; ?>
    </ul>

    <!-- Navigation -->
    <?php
      // Shared link builder: preserves the directory and current sort state.
      $pageUrl = function (int $p) use ($dir, $sortColumn, $sortOrder, $space) {
          return '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($dir)
               . '&page=' . $p
               . '&sort=' . urlencode($sortColumn)
               . '&order=' . urlencode($sortOrder)
               . '&space=' . urlencode($space);
      };
    ?>
    <?php
      // Show the A-Z bar whenever we are sorting by name and the directory
      // holds at least one item, folder or file -- NOT only when there is more
      // than one page. The old
      // `$totalPages > 1` gate meant the bar simply never appeared in folders
      // holding 12 items or fewer, which is nearly every folder in the private
      // space. Letters now carry an #alpha-<L> fragment, so on a single page
      // they scroll to the file instead of doing nothing.
    ?>
    <?php if ($showAlphaBar && !empty($letterPages)): ?>
      <?php
        // Buckets: show '#' only when it actually holds something; A-Z are always
        // rendered (greyed out when empty) so the bar keeps a stable layout.
        $buckets = [];
        if (isset($letterPages['#'])) { $buckets[] = '#'; }
        foreach (range('A', 'Z') as $L) { $buckets[] = $L; }
      ?>
      <nav class="alpha-nav" aria-label="Jump to items by first letter">
        <?php if ($currentPage > 1): ?>
          <a class="alpha-arrow" href="<?= $pageUrl($currentPage - 1) ?>" title="Previous page" rel="prev">&lsaquo;</a>
        <?php else: ?>
          <span class="alpha-arrow disabled" aria-hidden="true">&lsaquo;</span>
        <?php endif; ?>

        <?php foreach ($buckets as $bucket): ?>
          <?php if (isset($letterPages[$bucket])):
                  $targetPage = $letterPages[$bucket];
                  $isCurrent  = ($targetPage === $currentPage);
          ?>
            <?php $frag = '#alpha-' . ($bucket === '#' ? 'hash' : $bucket); ?>
            <a class="alpha-letter<?= $isCurrent ? ' current-letter' : '' ?>"
               href="<?= $pageUrl($targetPage) . $frag ?>"
               title="First '<?= htmlspecialchars($bucket) ?>' item<?= $totalPages > 1 ? ' &mdash; page ' . $targetPage : '' ?>"><?= htmlspecialchars($bucket) ?></a>
          <?php else: ?>
            <span class="alpha-letter disabled" aria-hidden="true"><?= htmlspecialchars($bucket) ?></span>
          <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($currentPage < $totalPages): ?>
          <a class="alpha-arrow" href="<?= $pageUrl($currentPage + 1) ?>" title="Next page" rel="next">&rsaquo;</a>
        <?php else: ?>
          <span class="alpha-arrow disabled" aria-hidden="true">&rsaquo;</span>
        <?php endif; ?>
      </nav>
    <?php elseif ($totalPages > 1): ?>
      <!-- Non-name sort (size/date): the alpha jump is meaningless, keep numbers. -->
      <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <a href="<?= $pageUrl($p) ?>" class="<?= ($p === $currentPage) ? 'current-page' : '' ?>"><?= $p; ?></a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  </section>
</main>

<?php
// Include the footer for scripts and closing tags.
require_once __DIR__ . '/../src/templates/footer.php';
// =============================================================================
// END: HTML View
// =============================================================================
