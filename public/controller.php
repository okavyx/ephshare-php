<?php
// --- START: AJAX Front Controller ---
declare(strict_types=1);

/**
 * This script acts as a single, secure entry point for all AJAX controller requests.
 * It routes requests to the appropriate script in the protected 'src/controllers/' directory.
 */

// 0. Authenticate. These endpoints only touch admin display preferences, but
// they were the one route in the app with no auth check at all. Every other
// front controller's targets guard themselves; these two did not.
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/config.php';
authenticateAdmin();

// 1. Determine the requested controller action.
// We expect a POST request with a JSON body: { "action": "some_action" }
// For simplicity with the current JS, we'll use a GET parameter for now.
$controller = $_GET['action'] ?? '';

// 2. Whitelist of allowed controller actions.
$allowedControllers = [
    'toggle_special_folders',
    'toggle_all_folders',
];

// 3. Validate and Route the Request.
if (in_array($controller, $allowedControllers)) {
    $controllerFile = __DIR__ . '/../src/controllers/' . $controller . '.php';

    if (file_exists($controllerFile)) {
        // The controller script is responsible for all further logic.
        require_once $controllerFile;
    } else {
        http_response_code(404);
        echo json_encode(['error' => "Controller file not found."]);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => "Invalid or missing controller action."]);
}

exit;
// --- END: AJAX Front Controller ---