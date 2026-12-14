<?php
// =============================================================================
// TEMPLATE: Footer
// =============================================================================
// This file contains the closing HTML tags for the page body and html.
// Crucially, it also contains the main JavaScript logic that powers the
// interactive elements of the dashboard (Forms, Toggles, Scroll Memory).
// =============================================================================
?>

<!--
    INCLUDE: Prism.js
    This library handles the syntax highlighting for the code viewer.
    We load it at the end of the body to ensure the page structure loads first.
-->
<script src="/assets/prism.js"></script>


<script>
/**
 * MAIN JAVASCRIPT EXECUTION
 * We wrap everything in a 'DOMContentLoaded' listener.
 * This ensures our code only runs AFTER the HTML is fully loaded and the
 * elements (buttons, forms) actually exist in the DOM.
 */
document.addEventListener('DOMContentLoaded', function() {

    // =========================================================================
    // SECTION 1: Inline Form Management (Rename / Move)
    // =========================================================================

    /**
     * Helper Function: hideAllForms
     * ----------------------------
     * Scans the document for all rename and move forms and hides them.
     * This ensures we don't have multiple cluttering drawers open at once.
     *
     * @param {HTMLElement|null} except - If provided, this specific form will
     *                                    remain open (skipped by the hider).
     */
    function hideAllForms(except) {
        // Select all elements with class 'rename-form' or 'move-form'
        document.querySelectorAll('.rename-form, .move-form').forEach(form => {
            // If this form is NOT the one we just clicked...
            if (form !== except) {
                // ...hide it by setting CSS display to 'none'.
                form.style.display = 'none';
            }
        });
    }

    /**
     * Helper Function: toggleForm
     * --------------------------
     * Handles the logic when a user clicks a "Rename" (pencil) or "Move" (folder) icon.
     *
     * @param {HTMLElement} btn - The specific button that was clicked.
     * @param {string} formClass - The class name of the form to look for (e.g., '.rename-form').
     */
    function toggleForm(btn, formClass) {
        // 1. Find the Parent: We look up the tree to find the main container (.item)
        //    that holds both this button and the target form.
        const item = btn.closest('.item');

        // 2. Find the Child: Inside that specific item, we look for the form.
        const form = item.querySelector(formClass);

        // Safety check: If for some reason the form isn't there, stop.
        if (!form) return;

        // 3. Check State: Is the form currently visible?
        const isVisible = form.style.display === 'block';

        // 4. Reset: Hide all other open forms on the page to keep things clean.
        hideAllForms(form);

        // 5. Toggle:
        if (!isVisible) {
            // If it was hidden, show it now.
            form.style.display = 'block';

            // Usability Bonus: Automatically put the cursor in the text box
            // so the user can start typing immediately.
            const input = form.querySelector('input[type="text"]');
            if (input) input.focus();
        } else {
            // If it was visible, clicking the button again hides it (toggle off).
            form.style.display = 'none';
        }
    }

    // Event Listener: Attach the toggle logic to all "Rename" buttons
    document.querySelectorAll('.rename-toggle').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault(); // Stop the link from jumping the page
            toggleForm(this, '.rename-form');
        });
    });

    // Event Listener: Attach the toggle logic to all "Move" buttons
    document.querySelectorAll('.move-toggle').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault(); // Stop the link from jumping the page
            toggleForm(this, '.move-form');
        });
    });


    // =========================================================================
    // SECTION 2: Folder Visibility Toggles (AJAX)
    // =========================================================================

    // Reference the <body> element because we toggle CSS classes on it.
    const bodyElement = document.body;

    /**
     * Function: updateToggleButton
     * ----------------------------
     * Reflects the current state on the switch. The LABEL is fixed in the
     * markup and must not be rewritten here: these controls describe state
     * ("Show special folders" is on / off), not the action a click performs.
     * Rewriting the label on click is what used to make them ambiguous.
     *
     * The body class marks the HIDDEN case, so checked is its inverse.
     */
    function updateToggleButton(button, className) {
        if (!button) return; // Safety check if button doesn't exist

        const isHidden = bodyElement.classList.contains(className);
        button.setAttribute('aria-checked', isHidden ? 'false' : 'true');
    }

    /**
     * Function: handleToggle
     * ----------------------
     * Performs the actual logic when a toggle button is clicked.
     * 1. Updates UI immediately (fast feel).
     * 2. Tells server to update session (via AJAX/Fetch).
     * 3. Reloads page to apply changes to the file list.
     */
    function handleToggle(actionName, className) {
        // 1. Immediate UI feedback: toggle the class
        bodyElement.classList.toggle(className);
        updateAllToggleButtons();

        // 2. Send command to server
        fetch(`/controller.php?action=${actionName}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' }
        })
        .then(response => {
            if (!response.ok) throw new Error('Network response was not ok');
            return response.json();
        })
        .then(data => {
            // 3. Reload the page to re-run the PHP logic with the new settings
            location.reload();
        })
        .catch(error => {
            console.error('Error updating session preference:', error);
            // If error, revert the UI change and warn user
            bodyElement.classList.toggle(className);
            updateAllToggleButtons();
            alert('Could not save your preference. Please try again.');
        });
    }

    // Setup the buttons
    const toggleSpecialFoldersBtn = document.getElementById('toggleSpecialFoldersBtn');
    const toggleAllFoldersBtn = document.getElementById('toggleAllFoldersBtn');

    // Central function to refresh both switches at once
    function updateAllToggleButtons() {
        updateToggleButton(toggleSpecialFoldersBtn, 'special-folders-are-hidden');
        updateToggleButton(toggleAllFoldersBtn, 'all-folders-are-hidden');
    }

    // Attach Click Listeners
    if (toggleSpecialFoldersBtn) {
        toggleSpecialFoldersBtn.addEventListener('click', () => handleToggle('toggle_special_folders', 'special-folders-are-hidden'));
    }
    if (toggleAllFoldersBtn) {
        toggleAllFoldersBtn.addEventListener('click', () => handleToggle('toggle_all_folders', 'all-folders-are-hidden'));
    }

    // Run once on load to re-sync with the server-rendered aria-checked state
    updateAllToggleButtons();


    // =========================================================================
    // SECTION 3: Scroll Memory (Prevent Jump-to-Top)
    // =========================================================================
    // This logic prevents the jarring experience of the page scrolling back to
    // the top (0,0) every time you perform an action like Rename or Delete.

    // Key: The name we use to store the position in the browser's memory
    const SCROLL_KEY = 'ephShare_scroll_position';

    // --- STEP A: RESTORE POSITION ---
    // Immediately on page load, check if we have a saved position.
    const savedPosition = sessionStorage.getItem(SCROLL_KEY);

    // If the URL carries a #fragment (the A-Z bar links to #alpha-<L>), the
    // browser is already scrolling to that element and restoring a remembered
    // position would yank the user away from the letter they just clicked.
    // The fragment is an explicit request; a remembered position is a guess.
    if (savedPosition && !window.location.hash) {
        // If we found a saved position, instantly scroll the window to that spot.
        window.scrollTo(0, parseInt(savedPosition));
        // Clean up: Remove the item so we don't get stuck there forever
        // (e.g., if the user manually refreshes later).
        sessionStorage.removeItem(SCROLL_KEY);
    }

    // --- STEP B: SAVE POSITION ---
    // We only want to save position on specific actions that cause a reload.

    // 1. Save on Form Submission (Delete, Rename, Move, Upload)
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function() {
            // Before the form submits and unloads the page, save the current Y (vertical) scroll.
            sessionStorage.setItem(SCROLL_KEY, window.scrollY);
        });
    });

    // 2. Save on "View Toggle" Clicks
    // The "Group by Type" toggle is a link, not a form, so we target it specifically.
    const groupToggleLink = document.querySelector('a[href*="toggle_grouping"]');
    if (groupToggleLink) {
        groupToggleLink.addEventListener('click', function() {
            sessionStorage.setItem(SCROLL_KEY, window.scrollY);
        });
    }

    // Note: We do NOT save scroll position when clicking normal folder links.
    // When you enter a new folder, you EXPECT to start at the top.

    // --- STEP C: NEVER SHOW A RESTORED (STALE) DASHBOARD ---
    // Pressing Back can restore this page from the browser's back-forward
    // cache: a pixel-perfect snapshot of how things looked earlier, served
    // without asking the server anything. Every state on this screen is then
    // potentially a lie -- a deleted file still listed, or worse, the front
    // page banner and toggle describing a page that is no longer the one the
    // public internet is being served.
    //
    // That is not hypothetical. On 2026-08-03 a restored dashboard showed the
    // front-page button un-highlighted from before it was set, which read as
    // "the page was removed" while the site was still serving it.
    //
    // event.persisted is true only for a bfcache restore, so a normal load
    // never reloads twice. The scroll position is handed to the mechanism
    // above first, so this costs the user nothing visible.
    window.addEventListener('pageshow', function(event) {
        if (event.persisted) {
            sessionStorage.setItem(SCROLL_KEY, window.scrollY);
            window.location.reload();
        }
    });


    // =========================================================================
    // SECTION 4: Share Button Clipboard Copy
    // =========================================================================
    // This handles copying shareable links to the clipboard when the Share button is clicked.

    /**
     * Function: copyToClipboard
     * ------------------------
     * Copies text to the clipboard using the modern Clipboard API with fallback
     * for older browsers.
     *
     * @param {string} text - The text to copy to clipboard
     * @returns {Promise<boolean>} - True if successful, false otherwise
     */
    async function copyToClipboard(text) {
        // Try modern Clipboard API first
        if (navigator.clipboard && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(text);
                return true;
            } catch (err) {
                console.error('Clipboard API failed:', err);
                // Fall through to fallback method
            }
        }

        // Fallback for older browsers
        try {
            const textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';
            textArea.style.left = '-999999px';
            textArea.style.top = '-999999px';
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();

            const successful = document.execCommand('copy');
            document.body.removeChild(textArea);
            return successful;
        } catch (err) {
            console.error('Fallback copy failed:', err);
            return false;
        }
    }

    /**
     * Function: showShareFeedback
     * --------------------------
     * Shows user feedback when a link is copied to clipboard.
     * Creates a temporary message element.
     */
    function showShareFeedback(message) {
        // Create feedback element
        const feedback = document.createElement('div');
        feedback.textContent = message;
        feedback.style.cssText = 'position: fixed; top: 20px; right: 20px; background: #28a745; color: white; padding: 12px 20px; border-radius: 4px; box-shadow: 0 2px 8px rgba(0,0,0,0.2); z-index: 10000; font-size: 14px;';
        document.body.appendChild(feedback);

        // Remove after 2 seconds
        setTimeout(() => {
            if (feedback.parentNode) {
                feedback.parentNode.removeChild(feedback);
            }
        }, 2000);
    }

    // Attach click listeners to all Share buttons
    document.querySelectorAll('.share-btn').forEach(btn => {
        btn.addEventListener('click', async function(e) {
            e.preventDefault();

            const shareUrl = this.getAttribute('data-share-url');
            if (!shareUrl) {
                console.error('No share URL found');
                return;
            }

            // Build full URL
            const protocol = window.location.protocol;
            const host = window.location.host;
            const fullUrl = protocol + '//' + host + '/' + shareUrl;

            // Copy to clipboard
            const success = await copyToClipboard(fullUrl);

            if (success) {
                showShareFeedback('Share link copied to clipboard!');
            } else {
                showShareFeedback('Failed to copy link. Please copy manually.');
            }
        });
    });
});
</script>
</body>
</html>
