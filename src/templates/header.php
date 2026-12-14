<?php
// --- START: Reusable Header Template ---

/**
 * This template generates the top part of the HTML document, including the <head>
 * section and the main navigation bar.
 */

$pageTitle = $pageTitle ?? 'Admin Dashboard';

// The brand link now uses the constant for the admin root link.
$adminRootLink = htmlspecialchars('/' . ADMIN_DASHBOARD_FILE);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo htmlspecialchars($pageTitle); ?></title>
  <?php // Cache-bust the stylesheet by its mtime so edits show up immediately
        // (browsers and any CDN key off the ?v= value). ?>
  <link rel="stylesheet" href="/assets/styles.css?v=<?= @filemtime(__DIR__ . '/../../public/assets/styles.css') ?: '1' ?>">
  <link rel="stylesheet" href="/assets/prism.css">
  <link rel="apple-touch-icon" sizes="180x180" href="/assets/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="/assets/favicon-16x16.png">
  <link rel="manifest" href="/assets/site.webmanifest">
  <link rel="icon" href="/assets/favicon.ico" type="image/x-icon">
</head>
<?php // has-fixed-header pays for the <header> below, which is position:fixed and
      // so occupies no space in the flow. Set here, in the template that emits
      // the header, so the two cannot get separated. ?>
<body class="has-fixed-header <?php echo spaceBodyClass(); ?> <?php if (!$showSpecialFolders) { echo 'special-folders-are-hidden'; } ?> <?php if (!$showAllFolders) { echo 'all-folders-are-hidden'; } ?>">

<header>
  <nav class="main-nav">
    <div class="nav-left">
      <a href="<?php echo $adminRootLink; ?>" class="brand-link">
        <span class="brand">ephShare</span>
      </a>
      <?php // Outside the brand link on purpose: it names the space you are in,
            // it is not part of the product name, and it should not be a click
            // target that navigates. ?>
      <?php echo spaceBadge(); ?>
    </div>
    <div class="nav-right">
      <form action="/logout.php" method="POST" class="logout-form"><?php csrfInput(); ?><button type="submit" class="logout-button">Logout</button></form>
    </div>
  </nav>
</header>