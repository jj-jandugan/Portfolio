<?php
if (!headers_sent()) {
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}
require_once __DIR__ . '/../db.php';

startAdminSession();
$authMeta = ensureAdminAuthRow($conn);
$rawRecoveryEmail = trim((string)($authMeta['recovery_email'] ?? ''));
$currentRecoveryEmail = ($rawRecoveryEmail !== '' && !isSameAsProfileEmail($conn, $rawRecoveryEmail))
    ? $rawRecoveryEmail
    : '';
$recoveryQuestion = trim((string)($authMeta['recovery_question'] ?? 'What is your Admin Recovery Key?'));
if ($recoveryQuestion === '') {
    $recoveryQuestion = 'What is your Admin Recovery Key?';
}
$emailHint = getMaskedAdminEmailHint($conn);
$isDefaultPin = isDefaultPinValue($authMeta['is_default_pin'] ?? 0);

// 0. Handle Lock / Logout Action
if (
    (isset($_GET['action']) && $_GET['action'] === 'lock') ||
    ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pin_gate_action']) && $_POST['pin_gate_action'] === 'lock')
) {
    lockAdminSession();
    header('Location: admin.php');
    exit();
}

// 0b. Server-Side Fallback Handlers for PIN Unlock & Forgot-PIN Reset
$pinGateError = '';
$activePinPanel = (isset($_GET['panel']) && $_GET['panel'] === 'reset') ? 'reset' : 'unlock';
$prefillResetEmail = '';

if (!isAdminUnlocked($conn) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pin_gate_action'])) {
    $gateAction = (string)$_POST['pin_gate_action'];
    $waitSeconds = checkPinRateLimit();

    if ($gateAction === 'unlock') {
        $activePinPanel = 'unlock';
        if ($waitSeconds > 0) {
            $pinGateError = "Too many failed attempts. Please wait {$waitSeconds} seconds.";
        } else {
            $submittedPin = trim((string)($_POST['pin'] ?? ''));
            if (!isValidPinFormat($submittedPin)) {
                $pinGateError = 'Please enter a valid 4 to 8 digit numeric PIN.';
            } elseif (verifyAdminPin($conn, $submittedPin)) {
                markAdminUnlocked($conn);
                header('Location: admin.php');
                exit();
            } else {
                $lockedFor = recordFailedPinAttempt();
                $pinGateError = $lockedFor > 0
                    ? "Incorrect PIN. Too many attempts — locked for {$lockedFor} seconds."
                    : 'Incorrect PIN. Access denied.';
            }
        }
    } elseif ($gateAction === 'reset_pin') {
        $activePinPanel = 'reset';
        $prefillResetEmail = trim((string)($_POST['recovery_email'] ?? ''));
        $submittedAnswer = trim((string)($_POST['recovery_answer'] ?? ''));
        $newPin = trim((string)($_POST['new_pin'] ?? ''));
        $confirmPin = trim((string)($_POST['confirm_pin'] ?? ''));

        if ($waitSeconds > 0) {
            $pinGateError = "Too many failed attempts. Please wait {$waitSeconds} seconds.";
        } elseif ($prefillResetEmail === '' || $submittedAnswer === '') {
            $pinGateError = 'Admin email address and recovery key / security answer are both required.';
        } elseif (!isValidNewPinFormat($newPin)) {
            $pinGateError = 'New PIN must be 4 to 6 numeric digits (0-9).';
        } elseif ($newPin !== $confirmPin) {
            $pinGateError = 'New PIN and Confirm New PIN do not match.';
        } else {
            $verify = verifyPinRecovery($conn, $prefillResetEmail, $submittedAnswer);
            if (!$verify['ok']) {
                if (!empty($verify['is_auth_failure'])) {
                    $lockedFor = recordFailedPinAttempt();
                    $pinGateError = $lockedFor > 0
                        ? "Verification failed. Locked for {$lockedFor} seconds due to repeated attempts."
                        : (string)$verify['error'];
                } else {
                    $pinGateError = (string)$verify['error'];
                }
            } else {
                try {
                    $saved = updateAdminPin($conn, $newPin);
                } catch (PDOException $e) {
                    error_log('Admin PIN reset error: ' . $e->getMessage());
                    $saved = false;
                }

                if ($saved) {
                    markAdminUnlocked($conn);
                    header('Location: admin.php');
                    exit();
                }
                $pinGateError = 'Failed to update PIN. Please try again.';
            }
        }
    }
}

// 0c. Render PIN Gate Screen When Session Is Locked
if (!isAdminUnlocked($conn)):
    $pinGateJsPath = __DIR__ . '/../javascript/pin-gate.js';
    $pinGateJsVer = is_file($pinGateJsPath) ? filemtime($pinGateJsPath) : '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin PIN Gate - Sentinel CMS</title>
    <link rel="stylesheet" href="/css/style.css?v=<?= @filemtime(__DIR__ . '/../css/style.css') ?: '1' ?>">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90' fill='%2300ff99'>></text></svg>">
</head>
<body class="admin-body pin-gate-body">
    <main class="pin-gate-wrapper">
        <div class="pin-gate-card">
            <div class="pin-gate-brand">
                <div class="site-logo">
                    <span class="accent">&gt;</span>
                    <span>JJJ.<span class="accent">dev</span></span>
                </div>
                <span class="pin-gate-badge">Sentinel CMS // Protected</span>
            </div>

            <!-- Panel 1: PIN Unlock Form -->
            <div id="pin-unlock-panel" class="pin-gate-panel<?= $activePinPanel === 'reset' ? ' is-hidden' : '' ?>">
                <div class="pin-gate-icon-wrap" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <rect x="4" y="11" width="16" height="10" rx="2"></rect>
                        <path d="M8 11V7a4 4 0 0 1 8 0v4"></path>
                        <circle cx="12" cy="16" r="1.25"></circle>
                    </svg>
                </div>

                <span class="section-tag">Access Control</span>
                <h1 class="pin-gate-title">Admin PIN Required</h1>
                <p class="pin-gate-subtitle">Enter your 4 to 6 digit numeric PIN to access the portfolio CMS.</p>

                <?php if ($isDefaultPin): ?>
                <div class="pin-setup-notice">
                    Default PIN: <code>1234</code> &bull; Default Recovery Key: <code>SENTINEL-RESET</code> (customize both in <strong>PIN &amp; Security</strong> after unlocking).
                </div>
                <?php endif; ?>

                <div
                    id="pin-unlock-feedback"
                    class="pin-gate-alert error<?= ($activePinPanel === 'unlock' && $pinGateError !== '') ? '' : ' is-hidden' ?>"
                    role="alert"
                ><?= ($activePinPanel === 'unlock' && $pinGateError !== '') ? htmlspecialchars($pinGateError) : '' ?></div>

                <form id="pin-unlock-form" method="POST" action="admin.php" autocomplete="off">
                    <input type="hidden" name="pin_gate_action" value="unlock">
                    <div class="form-group">
                        <label class="input-label" for="pin-unlock-input">Security PIN</label>
                        <div class="pin-input-group">
                            <input
                                type="password"
                                id="pin-unlock-input"
                                name="pin"
                                class="terminal-input pin-code-input"
                                inputmode="numeric"
                                pattern="\d{4,8}"
                                maxlength="8"
                                placeholder="&bull;&bull;&bull;&bull;"
                                data-numeric-pin="1"
                                required
                                autofocus
                            >
                            <button
                                type="button"
                                class="pin-visibility-btn"
                                data-toggle-pin="pin-unlock-input"
                                aria-label="Show or hide PIN"
                                title="Show / Hide PIN"
                            >Show</button>
                        </div>
                    </div>

                    <button type="submit" id="pin-unlock-submit" class="btn btn-solid btn-full">
                        Unlock Admin CMS
                    </button>
                </form>

                <div class="pin-gate-footer-links">
                    <button type="button" id="btn-show-reset-panel" class="pin-text-link">
                        Forgot PIN? Reset PIN
                    </button>
                    <a href="index.php" class="pin-back-link">&larr; Live Portfolio</a>
                </div>
            </div>

            <!-- Panel 2: 4-Field Forgot PIN / Reset PIN Flow -->
            <div id="pin-reset-panel" class="pin-gate-panel<?= $activePinPanel === 'reset' ? '' : ' is-hidden' ?>">
                <div class="pin-gate-icon-wrap" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.78 7.78 5.5 5.5 0 0 1 7.78-7.78zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"></path>
                    </svg>
                </div>

                <span class="section-tag">Account Recovery</span>
                <h1 class="pin-gate-title">Reset Forgotten PIN</h1>
                <p class="pin-gate-subtitle">Verify ownership with your registered admin recovery email and recovery key / security answer to set a new 4&ndash;6 digit PIN.</p>

                <?php if ($emailHint !== ''): ?>
                <div class="pin-setup-notice">
                    Registered Recovery Email: <code><?= htmlspecialchars($emailHint) ?></code>
                </div>
                <?php endif; ?>

                <div
                    id="pin-reset-feedback"
                    class="pin-gate-alert error<?= ($activePinPanel === 'reset' && $pinGateError !== '') ? '' : ' is-hidden' ?>"
                    role="alert"
                ><?= ($activePinPanel === 'reset' && $pinGateError !== '') ? htmlspecialchars($pinGateError) : '' ?></div>

                <form id="pin-reset-form" method="POST" action="admin.php" autocomplete="off">
                    <input type="hidden" name="pin_gate_action" value="reset_pin">

                    <div class="form-group">
                        <label class="input-label" for="reset-admin-email">Admin Email Address</label>
                        <input
                            type="email"
                            id="reset-admin-email"
                            name="recovery_email"
                            class="terminal-input"
                            placeholder="<?= $emailHint !== '' ? htmlspecialchars($emailHint) : 'e.g. admin.recovery@gmail.com' ?>"
                            value="<?= htmlspecialchars($prefillResetEmail) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label class="input-label" for="reset-recovery-answer">
                            Recovery Key / Security Answer &mdash; <?= htmlspecialchars($recoveryQuestion) ?>
                        </label>
                        <div class="pin-input-group">
                            <input
                                type="password"
                                id="reset-recovery-answer"
                                name="recovery_answer"
                                class="terminal-input"
                                placeholder="Enter recovery key or security answer"
                                required
                            >
                            <button
                                type="button"
                                class="pin-visibility-btn"
                                data-toggle-pin="reset-recovery-answer"
                                aria-label="Show or hide recovery key or answer"
                                title="Show / Hide"
                            >Show</button>
                        </div>
                    </div>

                    <div class="grid grid-2">
                        <div class="form-group">
                            <label class="input-label" for="reset-new-pin">New PIN (4&ndash;6 Digits)</label>
                            <div class="pin-input-group">
                                <input
                                    type="password"
                                    id="reset-new-pin"
                                    name="new_pin"
                                    class="terminal-input pin-code-input"
                                    inputmode="numeric"
                                    pattern="\d{4,6}"
                                    maxlength="6"
                                    placeholder="&bull;&bull;&bull;&bull;"
                                    data-numeric-pin="1"
                                    data-pin-max="6"
                                    required
                                >
                                <button
                                    type="button"
                                    class="pin-visibility-btn"
                                    data-toggle-pin="reset-new-pin"
                                    aria-label="Show or hide new PIN"
                                    title="Show / Hide PIN"
                                >Show</button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="input-label" for="reset-confirm-pin">Confirm New PIN</label>
                            <div class="pin-input-group">
                                <input
                                    type="password"
                                    id="reset-confirm-pin"
                                    name="confirm_pin"
                                    class="terminal-input pin-code-input"
                                    inputmode="numeric"
                                    pattern="\d{4,6}"
                                    maxlength="6"
                                    placeholder="&bull;&bull;&bull;&bull;"
                                    data-numeric-pin="1"
                                    data-pin-max="6"
                                    required
                                >
                                <button
                                    type="button"
                                    class="pin-visibility-btn"
                                    data-toggle-pin="reset-confirm-pin"
                                    aria-label="Show or hide confirm PIN"
                                    title="Show / Hide PIN"
                                >Show</button>
                            </div>
                        </div>
                    </div>

                    <button type="submit" id="pin-reset-submit" class="btn btn-solid btn-full">
                        Verify &amp; Reset PIN
                    </button>
                </form>

                <div class="pin-gate-footer-links">
                    <button type="button" id="btn-show-unlock-panel" class="pin-text-link">
                        &larr; Back to PIN Unlock
                    </button>
                    <a href="index.php" class="pin-back-link">Live Portfolio</a>
                </div>
            </div>
        </div>
    </main>

    <script src="/javascript/pin-gate.js?v=<?= $pinGateJsVer ?>"></script>
</body>
</html>
<?php
    exit();
endif;

// 1. Server-Side Fallback Handler for Direct Multipart Project Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['project_form_action'])) {
    $upload = handleProjectImageUpload('project_image', $conn);
    if ($upload['error'] !== null) {
        header('Location: admin.php#sec-projects');
        exit();
    }

    $editId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $title = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $tags = trim((string)($_POST['tags'] ?? ''));
    $github_url = trim((string)($_POST['github_url'] ?? ''));
    $demo_url = trim((string)($_POST['demo_url'] ?? ''));
    $manualImg = trim((string)($_POST['image_url'] ?? ''));
    $existingImg = trim((string)($_POST['existing_image_url'] ?? ''));
    $removeImg = !empty($_POST['remove_image']) && (string)$_POST['remove_image'] === '1';

    if ($title !== '') {
        if ($editId > 0) {
            if ($upload['uploaded'] && $upload['path']) {
                $finalImage = $upload['path'];
            } elseif ($removeImg) {
                $finalImage = '';
            } elseif ($manualImg !== '' && strpos($manualImg, 'project_image.php') === false) {
                $finalImage = $manualImg;
            } elseif ($existingImg !== '' && strpos($existingImg, 'project_image.php') === false) {
                $finalImage = $existingImg;
            } else {
                $curStmt = $conn->prepare('SELECT image_url FROM projects WHERE id = ?');
                $curStmt->execute([$editId]);
                $curRow = $curStmt->fetch();
                $finalImage = (string)($curRow['image_url'] ?? '');
            }

            $stmt = $conn->prepare(
                'UPDATE projects SET title = ?, description = ?, image_url = ?, tags = ?, github_url = ?, demo_url = ? WHERE id = ?'
            );
            $stmt->execute([$title, $description, $finalImage, $tags, $github_url, $demo_url, $editId]);
        } else {
            $finalImage = ($upload['uploaded'] && $upload['path']) ? $upload['path'] : $manualImg;
            $stmt = $conn->prepare(
                'INSERT INTO projects (title, description, image_url, tags, github_url, demo_url) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$title, $description, $finalImage, $tags, $github_url, $demo_url]);
        }
    }
    header('Location: admin.php#sec-projects');
    exit();
}

// 2. Fetch Initial Dashboard Data (Projects read via SQL VIEW v_portfolio_projects)
ensureProjectsViewExists($conn);

$profile = [];
try {
    $profileRes = $conn->query('SELECT * FROM profile WHERE id = 1 LIMIT 1');
    $profile = ($profileRes ? $profileRes->fetch() : null) ?: [];
} catch (PDOException $e) {
    error_log('Profile fetch error: ' . $e->getMessage());
}

$msgCount = 0;
try {
    $msgRes = $conn->query('SELECT COUNT(*) AS cnt FROM messages');
    $msgRow = $msgRes ? $msgRes->fetch() : null;
    $msgCount = (int)($msgRow['cnt'] ?? 0);
} catch (PDOException $e) {
    error_log('Messages count error: ' . $e->getMessage());
}

$projCount = 0;
try {
    $projRes = $conn->query('SELECT COUNT(*) AS cnt FROM v_portfolio_projects');
    $projRow = $projRes ? $projRes->fetch() : null;
    $projCount = (int)($projRow['cnt'] ?? 0);
} catch (PDOException $e) {
    try {
        $projRes = $conn->query('SELECT COUNT(*) AS cnt FROM projects');
        $projRow = $projRes ? $projRes->fetch() : null;
        $projCount = (int)($projRow['cnt'] ?? 0);
    } catch (PDOException $inner) {
        error_log('Projects count error: ' . $inner->getMessage());
    }
}

$skillCount = 0;
try {
    $skillRes = $conn->query('SELECT COUNT(*) AS cnt FROM skills');
    $skillRow = $skillRes ? $skillRes->fetch() : null;
    $skillCount = (int)($skillRow['cnt'] ?? 0);
} catch (PDOException $e) {
    error_log('Skills count error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portfolio CMS - Control Panel</title>
    <link rel="stylesheet" href="/css/style.css?v=<?= @filemtime(__DIR__ . '/../css/style.css') ?: '1' ?>">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90' fill='%2300ff99'>></text></svg>">
</head>
<body class="admin-body">
    <div class="admin-layout" id="admin-layout">
        <!-- Dark Sidebar Navigation (Collapses to Mini Icon Rail) -->
        <aside class="admin-sidebar" id="admin-sidebar" aria-expanded="true">
            <div class="admin-sidebar-inner">
                <div class="admin-sidebar-header">
                    <div class="site-logo">
                        <button
                            type="button"
                            id="sidebar-toggle-btn"
                            class="sidebar-logo-chevron"
                            data-sidebar-toggle="1"
                            aria-label="Collapse sidebar"
                            aria-expanded="true"
                            aria-controls="admin-sidebar"
                            title="Collapse sidebar"
                        >
                            <span id="sidebar-toggle-arrow" class="sidebar-toggle-glyph">&lt;</span>
                        </button>
                        <span class="sidebar-brand-text">JJJ.<span class="accent">dev</span></span>
                    </div>
                    <div class="admin-sidebar-subtitle">
                        Sentinel CMS // REST v1
                    </div>
                </div>

                <ul class="admin-sidebar-menu">
                    <li>
                        <a href="#sec-profile" class="admin-sidebar-link active" title="Profile Info" aria-label="Profile Info">
                            <span class="sidebar-nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24">
                                    <circle cx="12" cy="8" r="4"></circle>
                                    <path d="M4.5 20a7.5 7.5 0 0 1 15 0"></path>
                                </svg>
                            </span>
                            <span class="sidebar-link-text">Profile Info</span>
                        </a>
                    </li>
                    <li>
                        <a href="#sec-skills" class="admin-sidebar-link" title="Skills &amp; Tech" aria-label="Skills and Tech">
                            <span class="sidebar-nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24">
                                    <polyline points="16 18 22 12 16 6"></polyline>
                                    <polyline points="8 6 2 12 8 18"></polyline>
                                    <line x1="14" y1="4" x2="10" y2="20"></line>
                                </svg>
                            </span>
                            <span class="sidebar-link-text">Skills &amp; Tech</span>
                        </a>
                    </li>
                    <li>
                        <a href="#sec-projects" class="admin-sidebar-link" title="Projects" aria-label="Projects">
                            <span class="sidebar-nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24">
                                    <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z"></path>
                                </svg>
                            </span>
                            <span class="sidebar-link-text">Projects</span>
                        </a>
                    </li>
                    <li>
                        <a href="#sec-messages" class="admin-sidebar-link" title="Messages (<?= $msgCount ?>)" aria-label="Messages (<?= $msgCount ?>)">
                            <span class="sidebar-nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24">
                                    <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                                    <polyline points="3 7 12 13 21 7"></polyline>
                                </svg>
                            </span>
                            <span class="sidebar-link-text">Messages (<?= $msgCount ?>)</span>
                        </a>
                    </li>
                    <li>
                        <a href="#sec-security" class="admin-sidebar-link" title="PIN &amp; Security" aria-label="PIN and Security">
                            <span class="sidebar-nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24">
                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                                </svg>
                            </span>
                            <span class="sidebar-link-text">PIN &amp; Security</span>
                        </a>
                    </li>
                </ul>

                <div class="admin-sidebar-footer">
                    <a href="admin.php?action=lock" class="btn btn-sm btn-danger btn-full sidebar-footer-btn" data-lock-cms="1" title="Lock CMS" aria-label="Lock CMS">
                        <span class="sidebar-nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <rect x="4" y="11" width="16" height="10" rx="2"></rect>
                                <path d="M8 11V7a4 4 0 0 1 8 0v4"></path>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Lock CMS</span>
                    </a>
                    <a href="index.php" class="btn btn-sm btn-outline btn-full sidebar-footer-btn" title="Live Portfolio" aria-label="Live Portfolio">
                        <span class="sidebar-nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <line x1="19" y1="12" x2="5" y2="12"></line>
                                <polyline points="12 19 5 12 12 5"></polyline>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Live Portfolio</span>
                    </a>
                </div>
            </div>
        </aside>

        <!-- Dark Outer Workspace -->
        <main class="admin-main">
            <!-- Dark Topbar Header -->
            <div class="admin-topbar">
                <div class="admin-topbar-start">
                    <div class="admin-topbar-left">
                        <span class="section-tag">Sentinel CMS // CRUD</span>
                        <h1>Your portfolio, under control.</h1>
                        <p>Modify portfolio data without touching codebase.</p>
                    </div>
                </div>
                <div class="admin-topbar-actions">
                    <a href="admin.php?action=lock" class="btn btn-sm btn-outline topbar-lock-btn" data-lock-cms="1" title="Lock Admin CMS">
                        <span class="sidebar-nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <rect x="4" y="11" width="16" height="10" rx="2"></rect>
                                <path d="M8 11V7a4 4 0 0 1 8 0v4"></path>
                            </svg>
                        </span>
                        <span>Lock CMS</span>
                    </a>
                </div>
            </div>

            <!-- Two-Column Workspace Grid -->
            <div class="admin-content-grid">
                <!-- Light Theme Editing Area -->
                <div class="admin-main-column admin-editing-area">

                    <!-- Section 1: Profile & Bio Information -->
                    <section id="sec-profile" class="admin-card">
                        <div class="admin-card-header">
                            <div>
                                <span class="section-tag">Identity Configuration</span>
                                <h2>Profile &amp; About Details</h2>
                            </div>
                        </div>

                        <form id="profile-form">
                            <div class="grid grid-2">
                                <div class="form-group">
                                    <label class="input-label" for="profile-name">Full Name</label>
                                    <input type="text" id="profile-name" class="terminal-input" value="<?= htmlspecialchars($profile['name'] ?? '') ?>" required>
                                </div>
                                <div class="form-group">
                                    <label class="input-label" for="profile-title">Headline / Title</label>
                                    <input type="text" id="profile-title" class="terminal-input" value="<?= htmlspecialchars($profile['title'] ?? '') ?>" required>
                                </div>
                            </div>

                            <div class="grid grid-2">
                                <div class="form-group">
                                    <label class="input-label" for="profile-status">System Status Text</label>
                                    <input type="text" id="profile-status" class="terminal-input" value="<?= htmlspecialchars($profile['status'] ?? 'System Status: Online') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="input-label" for="profile-email">Email Address</label>
                                    <input type="email" id="profile-email" class="terminal-input" value="<?= htmlspecialchars($profile['email'] ?? '') ?>">
                                </div>
                            </div>

                            <div class="grid grid-2">
                                <div class="form-group">
                                    <label class="input-label" for="profile-phone">Phone Contact</label>
                                    <input type="text" id="profile-phone" class="terminal-input" value="<?= htmlspecialchars($profile['phone'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="input-label" for="profile-location">Location</label>
                                    <input type="text" id="profile-location" class="terminal-input" value="<?= htmlspecialchars($profile['location'] ?? '') ?>">
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="input-label" for="profile-hero-desc">Hero Introduction Subtitle</label>
                                <input type="text" id="profile-hero-desc" class="terminal-input" value="<?= htmlspecialchars($profile['hero_description'] ?? 'Building reliable web systems and efficient software solutions with modern tech stacks.') ?>">
                            </div>

                            <div class="grid grid-2">
                                <div class="form-group">
                                    <label class="input-label" for="profile-who">About Me: Who I Am</label>
                                    <textarea id="profile-who" rows="4" class="terminal-input"><?= htmlspecialchars($profile['bio_who'] ?? '') ?></textarea>
                                </div>
                                <div class="form-group">
                                    <label class="input-label" for="profile-vision">About Me: My Vision</label>
                                    <textarea id="profile-vision" rows="4" class="terminal-input"><?= htmlspecialchars($profile['bio_vision'] ?? '') ?></textarea>
                                </div>
                            </div>

                            <div class="grid grid-2">
                                <div class="form-group">
                                    <label class="input-label" for="profile-github">GitHub URL</label>
                                    <input type="text" id="profile-github" class="terminal-input" placeholder="https://github.com/username" value="<?= htmlspecialchars($profile['github_url'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="input-label" for="profile-linkedin">LinkedIn URL</label>
                                    <input type="text" id="profile-linkedin" class="terminal-input" placeholder="https://linkedin.com/in/username" value="<?= htmlspecialchars($profile['linkedin_url'] ?? '') ?>">
                                </div>
                            </div>

                            <div class="grid grid-2">
                                <div class="form-group">
                                    <label class="input-label" for="profile-gmail">Gmail (Email or Mailto Link)</label>
                                    <input type="text" id="profile-gmail" class="terminal-input" placeholder="your.email@gmail.com" value="<?= htmlspecialchars($profile['gmail_url'] ?? ($profile['email'] ?? '')) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="input-label" for="profile-facebook">Facebook URL</label>
                                    <input type="text" id="profile-facebook" class="terminal-input" placeholder="https://facebook.com/username" value="<?= htmlspecialchars($profile['facebook_url'] ?? '') ?>">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-solid">Save Profile Information</button>
                        </form>
                    </section>

                    <!-- Section 2: Skills & Technology (Dynamic SkillIcons CDN) -->
                    <section id="sec-skills" class="admin-card">
                        <div class="admin-card-header">
                            <div>
                                <span class="section-tag">Zero Asset Upload // Auto Icon Generation</span>
                                <h2>Skills &amp; Technology</h2>
                                <p>Type technology name (e.g. JavaScript, PHP, Python, Docker). Logos fetch automatically from CDN.</p>
                            </div>
                        </div>

                        <!-- Rendered Category Blocks with Pill Tags -->
                        <div id="cms-skills-container">
                            <div class="cms-loading-placeholder">
                                [ Loading skills from REST API... ]
                            </div>
                        </div>
                    </section>

                    <!-- Section 3: Portfolio Projects -->
                    <section id="sec-projects" class="admin-card">
                        <div class="admin-card-header">
                            <div>
                                <span class="section-tag">CRUD Manager // Image Upload</span>
                                <h2>Portfolio Projects</h2>
                                <p>Upload project banner images into <code>img/</code>, manage tags, GitHub repos, and demo URLs.</p>
                            </div>
                            <button type="button" class="btn btn-sm btn-solid" id="btn-add-project-toggle">
                                + Add Project
                            </button>
                        </div>

                        <!-- Add/Edit Project Form (Focus Mode / Toggleable) -->
                        <div id="project-form-wrapper" class="project-form-focus-box is-hidden">
                            <h2 id="project-form-heading" class="project-form-heading">
                                Add New Project Deployment
                            </h2>
                            <form id="project-form" action="admin.php" method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="project_form_action" value="1">
                                <input type="hidden" id="project-id" name="id" value="">
                                <input type="hidden" id="project-existing-img" name="existing_image_url" value="">

                                <div class="form-group">
                                    <label class="input-label" for="project-title">Project Title</label>
                                    <input type="text" id="project-title" name="title" class="terminal-input" placeholder="e.g. College Clearance Processing System" required>
                                </div>

                                <div class="form-group">
                                    <label class="input-label" for="project-desc">Description</label>
                                    <textarea id="project-desc" name="description" rows="3" class="terminal-input" placeholder="Summary of what the project does..." required></textarea>
                                </div>

                                <div class="form-group">
                                    <label class="input-label" for="project-tags">Tags (comma separated)</label>
                                    <input type="text" id="project-tags" name="tags" class="terminal-input" placeholder="PHP, MySQL, PHPMailer, Composer" required>
                                </div>

                                <div class="grid grid-2">
                                    <div class="form-group">
                                        <label class="input-label" for="project-github">GitHub Repository URL</label>
                                        <input type="url" id="project-github" name="github_url" class="terminal-input" placeholder="https://github.com/username/project">
                                    </div>
                                    <div class="form-group">
                                        <label class="input-label" for="project-demo">Live Demo URL (optional)</label>
                                        <input type="url" id="project-demo" name="demo_url" class="terminal-input" placeholder="https://demo.example.com">
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label class="input-label" for="project-image-file">Upload Project Banner Image (JPG, PNG, WEBP, GIF &bull; Max 5 MB)</label>
                                    <input
                                        type="file"
                                        id="project-image-file"
                                        name="project_image"
                                        accept="image/*"
                                        class="terminal-input file-upload-input"
                                    >
                                    <p class="field-hint">Select an image file to upload into <code>img/</code>. When editing, leave empty to keep the current image.</p>
                                </div>

                                <div id="project-image-preview-box" class="image-preview-panel is-hidden">
                                    <img id="project-image-preview" src="" alt="Project banner preview" class="image-preview-thumb">
                                    <div class="image-preview-details">
                                        <span id="project-image-status" class="image-preview-label">Current Project Image</span>
                                        <code id="project-image-path-code" class="image-preview-path"></code>
                                        <label id="remove-image-label" class="remove-image-toggle is-hidden" for="project-remove-img">
                                            <input type="checkbox" id="project-remove-img" name="remove_image" value="1">
                                            <span>Remove current image on save</span>
                                        </label>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label class="input-label" for="project-img">Or Relative Image Path / URL (Optional fallback)</label>
                                    <input type="text" id="project-img" name="image_url" class="terminal-input" placeholder="img/project-clearance.png">
                                </div>

                                <div class="project-form-actions">
                                    <button type="submit" id="project-submit-btn" class="btn btn-solid">Execute: Insert Project</button>
                                    <button type="button" id="project-cancel-btn" class="btn btn-outline">Cancel</button>
                                </div>
                            </form>
                        </div>

                        <!-- Rendered Projects List -->
                        <div id="cms-projects-list">
                            <div class="cms-loading-placeholder">
                                [ Loading deployments from v_portfolio_projects... ]
                            </div>
                        </div>
                    </section>

                    <!-- Section 4: Contact Messages -->
                    <section id="sec-messages" class="admin-card">
                        <div class="admin-card-header">
                            <div>
                                <span class="section-tag">Inbound Transmissions</span>
                                <h2>Contact Messages</h2>
                                <p>Inquiries received from your public portfolio contact form.</p>
                            </div>
                        </div>

                        <?php
                        $messageRows = [];
                        try {
                            $messagesStmt = $conn->query('SELECT * FROM messages ORDER BY id DESC LIMIT 20');
                            $messageRows = $messagesStmt ? $messagesStmt->fetchAll() : [];
                        } catch (PDOException $e) {
                            error_log('Messages list error: ' . $e->getMessage());
                        }
                        if (!empty($messageRows)):
                        ?>
                        <div class="messages-cms-list">
                            <?php foreach ($messageRows as $m): ?>
                            <div class="message-cms-card">
                                <div class="message-cms-meta">
                                    <div>
                                        <strong class="message-sender-name"><?= htmlspecialchars((string)($m['name'] ?? '')) ?></strong>
                                        <span class="message-sender-email">&lt;<?= htmlspecialchars((string)($m['email'] ?? '')) ?>&gt;</span>
                                    </div>
                                    <span class="message-timestamp"><?= htmlspecialchars((string)($m['created_at'] ?? '')) ?></span>
                                </div>
                                <p class="message-body-text">
                                    <?= nl2br(htmlspecialchars((string)($m['message'] ?? ''))) ?>
                                </p>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div class="cms-empty-messages">
                            [ NO TRANSMISSIONS RECEIVED YET ]
                        </div>
                        <?php endif; ?>
                    </section>

                    <!-- Section 5: PIN & Security Settings -->
                    <section id="sec-security" class="admin-card">
                        <div class="admin-card-header">
                            <div>
                                <span class="section-tag">Access Control &amp; Recovery</span>
                                <h2>PIN &amp; Security</h2>
                                <p>Configure your private Admin Recovery Email + Security Answer (used on the Forgot-PIN screen) and manage your 4&ndash;6 digit Admin PIN.</p>
                            </div>
                        </div>

                        <div class="security-recovery-banner">
                            <span>Active Admin Recovery Email:</span>
                            <code id="active-recovery-email-badge"><?= $currentRecoveryEmail !== '' ? htmlspecialchars($currentRecoveryEmail) : 'Not set yet — configure below before changing PIN' ?></code>
                        </div>

                        <div class="grid grid-2 security-panels-grid">
                            <!-- Subpanel 1: Forgot-PIN Account Recovery Settings -->
                            <div class="security-subpanel">
                                <h3 class="security-subpanel-title">Forgot-PIN Recovery Setup</h3>
                                <p class="field-hint security-subpanel-desc">
                                    Identifies your admin account and proves ownership on the Forgot-PIN screen. Recovery email must differ from your public profile email<?= !empty($profile['email']) ? ' (<code>' . htmlspecialchars($profile['email']) . '</code>)' : '' ?>.
                                </p>

                                <form id="recovery-settings-form" autocomplete="off">
                                    <div class="form-group">
                                        <label class="input-label" for="sec-recovery-email">Admin Recovery Email</label>
                                        <input
                                            type="email"
                                            id="sec-recovery-email"
                                            class="terminal-input"
                                            placeholder="e.g. admin.recovery@gmail.com"
                                            value="<?= htmlspecialchars($currentRecoveryEmail) ?>"
                                            required
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label class="input-label" for="sec-recovery-question">Security Question Prompt</label>
                                        <input
                                            type="text"
                                            id="sec-recovery-question"
                                            class="terminal-input"
                                            placeholder="e.g. What is my secret recovery phrase?"
                                            value="<?= htmlspecialchars($recoveryQuestion) ?>"
                                            required
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label class="input-label" for="sec-recovery-answer">New Recovery Key / Security Answer</label>
                                        <div class="pin-input-group">
                                            <input
                                                type="password"
                                                id="sec-recovery-answer"
                                                class="terminal-input"
                                                placeholder="Enter new answer (or leave blank to keep current)"
                                            >
                                            <button
                                                type="button"
                                                class="pin-visibility-btn"
                                                data-toggle-pin="sec-recovery-answer"
                                                aria-label="Show or hide recovery answer"
                                            >Show</button>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="input-label" for="rec-current-pin">Current PIN (To Authorize)</label>
                                        <div class="pin-input-group">
                                            <input
                                                type="password"
                                                id="rec-current-pin"
                                                class="terminal-input"
                                                inputmode="numeric"
                                                pattern="\d{4,8}"
                                                maxlength="8"
                                                placeholder="Enter current PIN"
                                                data-numeric-pin="1"
                                                required
                                            >
                                            <button
                                                type="button"
                                                class="pin-visibility-btn"
                                                data-toggle-pin="rec-current-pin"
                                                aria-label="Show or hide current PIN"
                                            >Show</button>
                                        </div>
                                    </div>

                                    <button type="submit" id="btn-save-recovery" class="btn btn-solid">
                                        Save Recovery Settings
                                    </button>
                                </form>
                            </div>

                            <!-- Subpanel 2: Change Admin PIN -->
                            <div class="security-subpanel">
                                <h3 class="security-subpanel-title">Change Admin PIN</h3>
                                <p class="field-hint security-subpanel-desc">Set a new 4 to 6 digit numeric PIN and confirm it to prevent typos.</p>

                                <form id="change-pin-form" autocomplete="off">
                                    <div class="form-group">
                                        <label class="input-label" for="sec-current-pin">Current PIN</label>
                                        <div class="pin-input-group">
                                            <input
                                                type="password"
                                                id="sec-current-pin"
                                                class="terminal-input"
                                                inputmode="numeric"
                                                pattern="\d{4,8}"
                                                maxlength="8"
                                                placeholder="Enter current PIN"
                                                data-numeric-pin="1"
                                                required
                                            >
                                            <button
                                                type="button"
                                                class="pin-visibility-btn"
                                                data-toggle-pin="sec-current-pin"
                                                aria-label="Show or hide current PIN"
                                            >Show</button>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="input-label" for="sec-new-pin">New PIN (4&ndash;6 Digits)</label>
                                        <div class="pin-input-group">
                                            <input
                                                type="password"
                                                id="sec-new-pin"
                                                class="terminal-input"
                                                inputmode="numeric"
                                                pattern="\d{4,6}"
                                                maxlength="6"
                                                placeholder="Enter new 4-6 digit PIN"
                                                data-numeric-pin="1"
                                                data-pin-max="6"
                                                required
                                            >
                                            <button
                                                type="button"
                                                class="pin-visibility-btn"
                                                data-toggle-pin="sec-new-pin"
                                                aria-label="Show or hide new PIN"
                                            >Show</button>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="input-label" for="sec-confirm-pin">Confirm New PIN</label>
                                        <div class="pin-input-group">
                                            <input
                                                type="password"
                                                id="sec-confirm-pin"
                                                class="terminal-input"
                                                inputmode="numeric"
                                                pattern="\d{4,6}"
                                                maxlength="6"
                                                placeholder="Re-enter new 4-6 digit PIN"
                                                data-numeric-pin="1"
                                                data-pin-max="6"
                                                required
                                            >
                                            <button
                                                type="button"
                                                class="pin-visibility-btn"
                                                data-toggle-pin="sec-confirm-pin"
                                                aria-label="Show or hide confirm PIN"
                                            >Show</button>
                                        </div>
                                    </div>

                                    <button type="submit" id="btn-save-pin" class="btn btn-solid">
                                        Update Admin PIN
                                    </button>
                                </form>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Right Sticky Summary & Tool Sidebar -->
                <div class="admin-side-panel">
                    <!-- Status & Quick Stats Card -->
                    <div class="admin-summary-card">
                        <div class="side-card-heading">
                            // Deployment Status
                        </div>
                        <div class="summary-stat-row">
                            <span class="summary-stat-label">System Status</span>
                            <span class="summary-stat-val status-online-flex">
                                <span class="admin-status-dot"></span> Online
                            </span>
                        </div>
                        <div class="summary-stat-row">
                            <span class="summary-stat-label">PIN Gate</span>
                            <span class="summary-stat-val">Unlocked</span>
                        </div>
                        <div class="summary-stat-row">
                            <span class="summary-stat-label">Total Projects</span>
                            <span class="summary-stat-val" id="stat-projects-count"><?= $projCount ?></span>
                        </div>
                        <div class="summary-stat-row">
                            <span class="summary-stat-label">Total Skills</span>
                            <span class="summary-stat-val" id="stat-skills-count"><?= $skillCount ?></span>
                        </div>
                        <div class="summary-stat-row">
                            <span class="summary-stat-label">Messages</span>
                            <span class="summary-stat-val"><?= $msgCount ?></span>
                        </div>
                        <div class="side-card-cta">
                            <a href="index.php" class="btn btn-solid btn-full">
                                Open Public Site &rarr;
                            </a>
                        </div>
                    </div>

                    <!-- Navigation Jump Links -->
                    <div class="admin-summary-card">
                        <div class="side-card-heading">
                            // Quick Jump
                        </div>
                        <ul class="quick-jump-list">
                            <li><a href="#sec-profile">&gt; Profile Details</a></li>
                            <li><a href="#sec-skills">&gt; Skills &amp; Technology</a></li>
                            <li><a href="#sec-projects">&gt; Portfolio Projects</a></li>
                            <li><a href="#sec-messages">&gt; Inbound Messages</a></li>
                            <li><a href="#sec-security">&gt; PIN &amp; Security</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Toast container -->
    <div id="toast-container" class="toast-container"></div>

    <!-- External Scripts Only -->
    <script src="/javascript/skill-icons.js?v=<?= @filemtime(__DIR__ . '/../javascript/skill-icons.js') ?: '1' ?>"></script>
    <script src="/javascript/admin.js?v=<?= @filemtime(__DIR__ . '/../javascript/admin.js') ?: '1' ?>"></script>
</body>
</html>
