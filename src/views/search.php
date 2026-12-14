<?php
// =============================================================================
// VIEW: Search Results
// =============================================================================
// This script performs a recursive search of the user content directory.
// It renders a fully interactive list that mimics the main dashboard, allowing
// users to Open, Edit, Rename, Move, and Delete items directly from results.
// =============================================================================
declare(strict_types=1);

// 1. Core Includes & Authentication
// -----------------------------------------------------------------------------
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();


// 2. Input Processing
// -----------------------------------------------------------------------------
$query = trim($_GET['q'] ?? '');
$space = requestSpace();
$searchRoot = spaceRoot($space);
if ($query === '') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "No search query provided.", "error");
}


// 3. Directory Scanning Logic
// -----------------------------------------------------------------------------

// A. Recursive Search Function
// This function crawls the directory tree looking for filename matches.
$results = [];
function searchFiles(string $dir, string $query, array &$results, string $relativePath = ''): void {
    $items = scandir($dir);
    foreach ($items as $item) {
        // Dotfiles (.htaccess and friends) are server config, never content.
        if ($item[0] === '.') continue;

        $fullPath = $dir . DIRECTORY_SEPARATOR . $item;
        $displayPath = $relativePath . $item;

        // Case-insensitive search match
        if (stripos($item, $query) !== false) {
            $results[] = $displayPath;
        }

        // If it's a directory, dive deeper (recursion)
        if (is_dir($fullPath)) {
            // Pass the updated relative path down the chain
            searchFiles($fullPath, $query, $results, $displayPath . '/');
        }
    }
}

// B. Folder Listing Function (For the "Move" Dropdown)
// To make the "Move" form work in search results, we need a list of ALL available
// folders in the system to populate the <select> box.
$allDirectoryFolders = [];
function getAllFolders(string $dir, array &$folderList, string $relativePath = ''): void {
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item[0] === '.') continue;

        $fullPath = $dir . DIRECTORY_SEPARATOR . $item;
        $currentRelativePath = ($relativePath ? $relativePath . '/' : '') . $item;

        if (is_dir($fullPath)) {
            // Add to our master list of folders
            $folderList[] = $currentRelativePath;
            // Recurse to find sub-folders
            getAllFolders($fullPath, $folderList, $currentRelativePath);
        }
    }
}

// Perform the scans
searchFiles($searchRoot, $query, $results);
getAllFolders($searchRoot, $allDirectoryFolders);

// Sort the folder list alphabetically for the dropdown
natcasesort($allDirectoryFolders);


// 4. Prepare Data for View
// -----------------------------------------------------------------------------
$pageTitle = 'Search Results';
$showSpecialFolders = $_SESSION['show_special_folders'] ?? true;
$showAllFolders = $_SESSION['show_all_folders'] ?? true;
$dir = $_GET['dir'] ?? '';
$editableExtensions = ['html', 'htm', 'txt', 'md', 'css', 'js', 'json', 'xml', 'csv'];

// --- RENDER VIEW ---
require_once __DIR__ . '/../templates/header.php';
?>

<div class="search-container">
    <h1>Search Results for "<?php echo htmlspecialchars($query); ?>"</h1>

    <?php if (count($results) > 0): ?>
        <ul class="item-list">
            <?php foreach ($results as $result):
                // Validate item existence (in case it was deleted since scan start)
                $fullResultPath = $searchRoot . DIRECTORY_SEPARATOR . $result;
                if (!file_exists($fullResultPath)) continue;

                // Determine item properties
                $is_dir = is_dir($fullResultPath);
                $item_name = basename($result);
                $item_dir = dirname($result);
                // Normalize root directory context
                if ($item_dir === '.') { $item_dir = ''; }

                // Determine styling class based on type
                $li_class = $is_dir ? 'folder-item' : 'file-item ext-' . strtolower(pathinfo($result, PATHINFO_EXTENSION));
            ?>
            <li class="item search-result-item <?= $li_class ?>">
                <div class="item-content">
                    <span class="icon"><?= $is_dir ? '📁' : '📄' ?></span>

                    <?php
                        // LOGIC: Determine the correct click behavior for the filename
                        $href = '#';
                        $target = '';
                        $ext = strtolower(pathinfo($item_name, PATHINFO_EXTENSION));

                        if ($is_dir) {
                            // Folders -> Go to Dashboard inside that folder
                            $href = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($result) . '&space=' . urlencode($space);
                        } else {
                            // NEW: Pass search context
                            $viewParams = "&file=" . urlencode($result) . "&from_search=" . urlencode($query) . "&space=" . urlencode($space);

                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'svg'])) {
                                $href = "/view.php?type=image" . $viewParams;
                            } elseif (in_array($ext, ['html', 'htm'])) {
                                // Opens at its public URL, served sandboxed.
                                $href = contentUrl($result, $space);
                                $target = '_blank';
                            } else {
                                $href = "/view.php?type=file" . $viewParams;
                            }
                        }
                    ?>
                    <a href="<?= $href ?>" <?php if ($target) echo 'target="' . $target . '"'; ?> class="search-result-path">
                        <?= htmlspecialchars($result) ?>
                    </a>
                </div>

                <div class="item-meta">
                    <span class="filesize"><?= !$is_dir ? formatBytes(filesize($fullResultPath)) : '' ?></span>
                    <span class="timestamp"><?= date('Y-m-d H:i:s', filemtime($fullResultPath)) ?></span>

                    <!-- --- ACTION BUTTONS --- -->
                    <div class="actions">
                        <?php if ($is_dir): ?>
                            <a href="/<?= ADMIN_DASHBOARD_FILE ?>?dir=<?= urlencode($result) ?>&space=<?= urlencode($space) ?>" class="btn-icon" title="Open Folder">📂</a>
                        <?php else: ?>
                            <?php if (in_array($ext, $editableExtensions)):
                                // Note: We pass 'from_search' so the editor knows to return here on save.
                                $edit_link = "/view.php?type=edit&file=" . urlencode($item_name) . "&dir=" . urlencode($item_dir) . "&from_search=" . urlencode($query) . "&space=" . urlencode($space);
                            ?>
                                <a href="<?= $edit_link ?>" class="btn-icon" title="Edit File">📝</a>
                            <?php endif; ?>

                            <?php if ($space === 'public'): ?>
                                <!-- Share Button -->
                                <a href="#" class="btn-icon share-btn" data-share-url="s.php?f=<?= urlencode($result) ?>" title="Share">🔗</a>
                            <?php endif; ?>
                        <?php endif; ?>

                        <!-- Toggle Rename Form -->
                        <a href="#" class="btn-icon rename-toggle" title="Rename">✏️</a>

                        <!-- Toggle Move Form -->
                        <a href="#" class="btn-icon move-toggle" title="Move">📂</a>

                        <!-- Delete Form (Inline) -->
                        <form action="/action.php" method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this item?');">
                            <?php csrfInput(); ?>
                            <input type="hidden" name="from_search" value="<?= htmlspecialchars($query) ?>">
                            <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                            <?php if ($is_dir): ?>
                                <input type="hidden" name="action" value="delete_folder">
                                <input type="hidden" name="folder" value="<?= htmlspecialchars($item_name) ?>">
                            <?php else: ?>
                                <input type="hidden" name="action" value="delete_file">
                                <input type="hidden" name="file" value="<?= htmlspecialchars($item_name) ?>">
                            <?php endif; ?>
                            <input type="hidden" name="dir" value="<?= htmlspecialchars($item_dir) ?>">
                            <button type="submit" class="btn-icon" title="Delete">🗑️</button>
                        </form>
                    </div>
                </div>

                <!-- --- DRAWER: Rename Form --- -->
                <form action="/action.php" method="POST" class="rename-form" style="display:none;">
                    <div class="form-row">
                        <?php csrfInput(); ?>
                        <!-- Pass 'from_search' to redirect back here after rename -->
                        <input type="hidden" name="from_search" value="<?= htmlspecialchars($query) ?>">
                        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="action" value="rename_item">
                        <input type="hidden" name="old_name" value="<?= htmlspecialchars($item_name) ?>">
                        <input type="hidden" name="target_dir" value="<?= htmlspecialchars($item_dir) ?>">
                        <input type="text" name="new_name" placeholder="New name" required>
                        <button type="submit" class="btn btn-small">Rename</button>
                    </div>
                </form>

                <!-- --- DRAWER: Move Form --- -->
                <!-- This was missing in previous versions. It now includes the dropdown. -->
                <form action="/action.php" method="POST" class="move-form" style="display:none;">
                    <div class="form-row">
                        <?php csrfInput(); ?>
                        <!-- Pass 'from_search' to redirect back here after move -->
                        <input type="hidden" name="from_search" value="<?= htmlspecialchars($query) ?>">
                        <input type="hidden" name="space" value="<?= htmlspecialchars($space) ?>">
                        <input type="hidden" name="action" value="move_item">
                        <input type="hidden" name="old_name" value="<?= htmlspecialchars($item_name) ?>">
                        <input type="hidden" name="target_dir" value="<?= htmlspecialchars($item_dir) ?>">

                        <!-- Destination Dropdown -->
                        <select name="new_parent">
                            <option value="">(Move to Root)</option>
                            <?php
                            // Populate dropdown with the folder list we generated at the top
                            foreach ($allDirectoryFolders as $targetFolder):
                                // Prevent moving a folder into itself (simple check)
                                if ($is_dir && $targetFolder === $result) continue;
                            ?>
                                <option value="<?= htmlspecialchars($targetFolder) ?>"><?= htmlspecialchars($targetFolder) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-small">Move</button>
                    </div>
                </form>

            </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p>No matching files or folders found.</p>
    <?php endif; ?>

    <p class="back-link">
        <a href="/<?= ADMIN_DASHBOARD_FILE ?>?space=<?= urlencode($space) ?>" class="btn">← Back to Admin</a>
    </p>
</div>

<?php
require_once __DIR__ . '/../templates/footer.php';
?>
