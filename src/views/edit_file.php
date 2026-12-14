<?php
// =============================================================================
// VIEW: File Editor
// =============================================================================
// This script provides a text area interface to edit the contents of a file.
// It handles "Context Awareness" to ensure that whether the user came from
// a specific pagination page OR a search result, they are returned to the
// exact same spot upon Cancel or Save.
// =============================================================================
declare(strict_types=1);

// 1. Core Includes & Authentication
// -----------------------------------------------------------------------------
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();


// 2. Input Processing & Validation
// -----------------------------------------------------------------------------
// Capture inputs from the URL query string.
$file_name = $_GET['file'] ?? '';
$dir_param = $_GET['dir'] ?? '';
$space = requestSpace();

// CAPTURE CONTEXT: Get the page number we came from (default to 1).
$page = $_GET['page'] ?? '1';

// Construct the relative path to the file.
$relativeFilePath = ($dir_param ? rtrim($dir_param, '/') . '/' : '') . $file_name;

// Security Check: Ensure the file exists and is inside the allowed uploads directory.
$safeFilePath = validateAndResolvePath($relativeFilePath, true, 'file', $space);

if ($safeFilePath === false) {
    // If invalid, bounce back to the dashboard (preserving page/dir context).
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($dir_param) . '&page=' . $page . '&space=' . urlencode($space), "File not found.", "error");
}


// 3. File Type & Extension Security
// -----------------------------------------------------------------------------
// Whitelist of allowed editable file types.
$allowedExtensions = ['html', 'htm', 'txt', 'md', 'css', 'js', 'json', 'xml', 'csv'];
$fileExtension = strtolower(pathinfo($safeFilePath, PATHINFO_EXTENSION));

// If the extension isn't in the allowed list, deny access.
if (!in_array($fileExtension, $allowedExtensions)) {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($dir_param) . '&page=' . $page, "File not editable.", "error");
}


// 4. Load Content & Determine "Back" Destination
// -----------------------------------------------------------------------------
// Read the raw content of the file to populate the textarea.
$content = file_get_contents($safeFilePath);
$pageTitle = 'Edit File: ' . htmlspecialchars($file_name);

// LOGIC: Determine where the "Cancel" button should point.
$from_search_query = $_GET['from_search'] ?? '';

if (!empty($from_search_query)) {
    // Scenario A: User came from a Search Result.
    // Return them to the search page with their query intact.
    $cancel_link = "/view.php?type=search&q=" . urlencode($from_search_query) . '&space=' . urlencode($space);
} else {
    // Scenario B: User came from the Dashboard.
    // Return them to the specific directory AND pagination page they were on.
    $cancel_link = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($dir_param) . '&page=' . $page . '&space=' . urlencode($space);
}


// 5. Render View
// -----------------------------------------------------------------------------
// Setup variables for the standard header.
$showSpecialFolders = $_SESSION['show_special_folders'] ?? true;
$showAllFolders = $_SESSION['show_all_folders'] ?? true;
$dir = $dir_param;

require_once __DIR__ . '/../templates/header.php';
?>

<div class="editor-container">
    <h1>Editing: <?php echo htmlspecialchars($file_name); ?></h1>

    <!-- The Form submits to the action controller -->
    <form method="POST" action="/action.php">
        <?php csrfInput(); ?>

        <!-- ACTION CONFIGURATION -->
        <input type="hidden" name="action" value="save_file">
        <input type="hidden" name="file" value="<?php echo htmlspecialchars($file_name); ?>">
        <input type="hidden" name="dir" value="<?php echo htmlspecialchars($dir_param); ?>">
        <input type="hidden" name="space" value="<?php echo htmlspecialchars($space); ?>">

        <!-- CONTEXT PRESERVATION -->
        <!-- We must pass the page number to the save script so it can redirect back correctly. -->
        <input type="hidden" name="page" value="<?= htmlspecialchars((string)$page) ?>">

        <!-- If we came from search, pass that context along too. -->
        <?php if (!empty($from_search_query)): ?>
            <input type="hidden" name="from_search" value="<?= htmlspecialchars($from_search_query) ?>">
        <?php endif; ?>

        <!-- FIND & REPLACE TOOLBAR -->
        <div class="find-replace-toolbar">
            <div class="toolbar-buttons">
                <button type="button" class="btn btn-small" id="toggleFindReplace">🔍 Find & Replace</button>
                <button type="button" class="btn btn-small" id="selectAllBtn" onclick="selectAllText()">Select All</button>
            </div>
            <div id="findReplacePanel" class="find-replace-panel" style="display: none;">
                <div class="find-replace-controls">
                    <div class="find-replace-row">
                        <label for="findInput">Find:</label>
                        <input type="text" id="findInput" placeholder="Search text..." />
                        <button type="button" class="btn btn-small" onclick="findNext()">Next</button>
                        <button type="button" class="btn btn-small" onclick="findPrevious()">Previous</button>
                    </div>
                    <div class="find-replace-row">
                        <label for="replaceInput">Replace:</label>
                        <input type="text" id="replaceInput" placeholder="Replace with..." />
                        <button type="button" class="btn btn-small" onclick="replaceNext()">Replace</button>
                        <button type="button" class="btn btn-small" onclick="replaceAll()">Replace All</button>
                    </div>
                    <div class="find-replace-options">
                        <label>
                            <input type="checkbox" id="caseSensitive" />
                            Case sensitive
                        </label>
                        <label>
                            <input type="checkbox" id="wholeWord" />
                            Whole word
                        </label>
                        <span id="matchCount" class="match-count"></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- EDITOR AREA -->
        <div class="textarea-wrapper">
            <div id="highlightOverlay" class="highlight-overlay"></div>
            <textarea name="file_content" id="fileContentTextarea" class="file-editor-textarea"><?php echo htmlspecialchars($content); ?></textarea>
        </div>

        <!-- BUTTONS -->
        <div class="editor-actions">
            <button type="submit" class="btn">Save Changes</button>
            <!-- The Cancel button uses the dynamic link calculated above -->
            <a href="<?= htmlspecialchars($cancel_link) ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<script>
/**
 * Find & Replace Functionality for File Editor
 */
(function() {
    const textarea = document.getElementById('fileContentTextarea');
    const highlightOverlay = document.getElementById('highlightOverlay');
    if (!textarea || !highlightOverlay) return;

    let currentMatchIndex = -1;
    let matches = [];
    let searchText = '';

    // Sync scroll between textarea and overlay
    textarea.addEventListener('scroll', function() {
        highlightOverlay.scrollTop = textarea.scrollTop;
        highlightOverlay.scrollLeft = textarea.scrollLeft;
    });

    // Sync textarea and overlay dimensions
    function syncDimensions() {
        const style = window.getComputedStyle(textarea);
        highlightOverlay.style.width = style.width;
        highlightOverlay.style.height = style.height;
        highlightOverlay.style.padding = style.padding;
        highlightOverlay.style.border = style.border;
        highlightOverlay.style.fontSize = style.fontSize;
        highlightOverlay.style.fontFamily = style.fontFamily;
        highlightOverlay.style.lineHeight = style.lineHeight;
        highlightOverlay.style.whiteSpace = style.whiteSpace;
        highlightOverlay.style.wordWrap = style.wordWrap;
    }

    // Initial sync
    syncDimensions();
    window.addEventListener('resize', syncDimensions);

    /**
     * Toggle the find/replace panel visibility
     */
    function toggleFindReplace() {
        const panel = document.getElementById('findReplacePanel');
        if (panel.style.display === 'none') {
            panel.style.display = 'block';
            document.getElementById('findInput').focus();
        } else {
            panel.style.display = 'none';
            clearHighlights();
        }
    }

    // Attach click handler to button
    document.getElementById('toggleFindReplace').addEventListener('click', toggleFindReplace);
    window.toggleFindReplace = toggleFindReplace;

    /**
     * Clear all highlights and reset search state
     */
    function clearHighlights() {
        currentMatchIndex = -1;
        matches = [];
        searchText = '';
        highlightOverlay.innerHTML = '';
        updateMatchCount();
    }

    /**
     * Render highlights in the overlay
     */
    function renderHighlights() {
        if (!searchText || matches.length === 0) {
            highlightOverlay.innerHTML = '';
            return;
        }

        const text = textarea.value;
        let html = '';
        let lastIndex = 0;

        matches.forEach((match, index) => {
            // Add text before match
            const before = text.substring(lastIndex, match.start);
            html += escapeHtml(before);

            // Add highlighted match
            const matchText = text.substring(match.start, match.end);
            const isCurrent = index === currentMatchIndex;
            const className = isCurrent ? 'highlight-current' : 'highlight-match';
            html += `<mark class="${className}">${escapeHtml(matchText)}</mark>`;

            lastIndex = match.end;
        });

        // Add remaining text
        html += escapeHtml(text.substring(lastIndex));

        highlightOverlay.innerHTML = html;
    }

    /**
     * Escape HTML to prevent XSS
     */
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * Find all matches in the textarea
     */
    function findAllMatches() {
        const findText = document.getElementById('findInput').value;
        if (!findText) {
            clearHighlights();
            return;
        }

        searchText = findText;
        const caseSensitive = document.getElementById('caseSensitive').checked;
        const wholeWord = document.getElementById('wholeWord').checked;

        const text = textarea.value;
        const flags = caseSensitive ? 'g' : 'gi';
        let pattern = findText;

        // Escape special regex characters
        pattern = pattern.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

        // Add word boundary if whole word is checked
        if (wholeWord) {
            pattern = '\\b' + pattern + '\\b';
        }

        const regex = new RegExp(pattern, flags);
        matches = [];
        let match;

        while ((match = regex.exec(text)) !== null) {
            matches.push({
                start: match.index,
                end: match.index + match[0].length
            });
            // Prevent infinite loop on zero-length matches
            if (match[0].length === 0) {
                regex.lastIndex++;
            }
        }

        updateMatchCount();
    }

    /**
     * Update the match count display
     */
    function updateMatchCount() {
        const countEl = document.getElementById('matchCount');
        if (matches.length > 0) {
            countEl.textContent = `${currentMatchIndex + 1} of ${matches.length}`;
            countEl.style.color = '#28a745';
        } else if (searchText) {
            countEl.textContent = 'No matches';
            countEl.style.color = '#dc3545';
        } else {
            countEl.textContent = '';
        }
    }

    /**
     * Scroll to and select a match
     */
    function goToMatch(index) {
        if (matches.length === 0 || index < 0 || index >= matches.length) {
            return;
        }

        currentMatchIndex = index;
        const match = matches[currentMatchIndex];

        // Set selection
        textarea.focus();
        textarea.setSelectionRange(match.start, match.end);

        // Scroll into view - improved calculation
        const lineHeight = parseInt(getComputedStyle(textarea).lineHeight) || 20;
        const textBeforeMatch = textarea.value.substring(0, match.start);
        const linesBefore = textBeforeMatch.split('\n').length - 1;

        // Calculate the position of the match in pixels
        const matchLinePosition = linesBefore * lineHeight;
        const textareaHeight = textarea.clientHeight;
        const scrollOffset = textareaHeight / 3; // Position match in upper third of visible area

        // Calculate optimal scroll position
        let targetScrollTop = matchLinePosition - scrollOffset;

        // Ensure we don't scroll past the top
        if (targetScrollTop < 0) {
            targetScrollTop = 0;
        }

        // Ensure we don't scroll past the bottom
        const maxScroll = textarea.scrollHeight - textareaHeight;
        if (targetScrollTop > maxScroll) {
            targetScrollTop = maxScroll;
        }

        textarea.scrollTop = targetScrollTop;

        updateMatchCount();
        renderHighlights(); // Re-render to update current highlight
    }

    /**
     * Select all text in the textarea
     */
    window.selectAllText = function() {
        textarea.focus();
        textarea.select();
        // Also select for mobile devices
        if (textarea.setSelectionRange) {
            textarea.setSelectionRange(0, textarea.value.length);
        }
    };

    /**
     * Find next match
     */
    window.findNext = function() {
        findAllMatches();
        if (matches.length > 0) {
            currentMatchIndex = (currentMatchIndex + 1) % matches.length;
            goToMatch(currentMatchIndex);
        }
    };

    /**
     * Find previous match
     */
    window.findPrevious = function() {
        findAllMatches();
        if (matches.length > 0) {
            currentMatchIndex = (currentMatchIndex - 1 + matches.length) % matches.length;
            goToMatch(currentMatchIndex);
        }
    };

    /**
     * Replace current match
     */
    window.replaceNext = function() {
        if (matches.length === 0 || currentMatchIndex < 0) {
            findNext();
            return;
        }

        const replaceText = document.getElementById('replaceInput').value;
        const match = matches[currentMatchIndex];

        // Get current text
        const text = textarea.value;
        const before = text.substring(0, match.start);
        const after = text.substring(match.end);

        // Replace
        textarea.value = before + replaceText + after;

        // Adjust match positions after replacement
        const lengthDiff = replaceText.length - (match.end - match.start);
        for (let i = currentMatchIndex + 1; i < matches.length; i++) {
            matches[i].start += lengthDiff;
            matches[i].end += lengthDiff;
        }

        // Remove current match from array
        matches.splice(currentMatchIndex, 1);

        // Adjust index if needed
        if (currentMatchIndex >= matches.length) {
            currentMatchIndex = matches.length - 1;
        }

        updateMatchCount();

        // Re-find matches after replacement (in case replacement text matches search)
        if (searchText) {
            findAllMatches();
        }

        // Go to next match if available
        if (matches.length > 0) {
            if (currentMatchIndex >= matches.length) {
                currentMatchIndex = 0;
            }
            goToMatch(currentMatchIndex);
        } else {
            clearHighlights();
        }
    };

    /**
     * Replace all matches
     */
    window.replaceAll = function() {
        const findText = document.getElementById('findInput').value;
        const replaceText = document.getElementById('replaceInput').value;

        if (!findText) return;

        const caseSensitive = document.getElementById('caseSensitive').checked;
        const wholeWord = document.getElementById('wholeWord').checked;

        let pattern = findText;
        // Escape special regex characters
        pattern = pattern.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

        // Add word boundary if whole word is checked
        if (wholeWord) {
            pattern = '\\b' + pattern + '\\b';
        }

        const flags = caseSensitive ? 'g' : 'gi';
        const regex = new RegExp(pattern, flags);

        const replacedText = textarea.value.replace(regex, replaceText);
        textarea.value = replacedText;
        clearHighlights();

        // Show feedback
        const countEl = document.getElementById('matchCount');
        countEl.textContent = 'Replaced all matches';
        countEl.style.color = '#28a745';
        setTimeout(() => {
            countEl.textContent = '';
        }, 2000);
    };

    // Listen for changes to find input - just clear highlights, don't auto-search
    document.getElementById('findInput').addEventListener('input', function() {
        // Clear highlights when typing, but don't auto-jump to matches
        // User must click Next/Previous or press Enter to search
        clearHighlights();
    });

    // Re-render highlights when textarea content changes
    textarea.addEventListener('input', function() {
        if (searchText && matches.length > 0) {
            // Re-find matches when content changes
            findAllMatches();
            // Try to maintain current position if possible
            if (currentMatchIndex >= 0 && currentMatchIndex < matches.length) {
                goToMatch(currentMatchIndex);
            } else if (matches.length > 0) {
                currentMatchIndex = 0;
                goToMatch(0);
            }
        }
    });

    // Listen for Enter key in find input
    document.getElementById('findInput').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (e.shiftKey) {
                findPrevious();
            } else {
                findNext();
            }
        }
    });

    // Listen for Enter key in replace input
    document.getElementById('replaceInput').addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            replaceNext();
        }
    });

    // Keyboard shortcut: Ctrl+F or Cmd+F to open find
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
            e.preventDefault();
            const panel = document.getElementById('findReplacePanel');
            if (panel.style.display === 'none') {
                toggleFindReplace();
            } else {
                document.getElementById('findInput').focus();
            }
        }
    });
})();
</script>

<?php
require_once __DIR__ . '/../templates/footer.php';
?>
