<?php
// Optional direct JSON format query support (e.g. index.php?format=json)
if (isset($_GET['format']) && strtolower((string)$_GET['format']) === 'json') {
    require __DIR__ . '/projects.php';
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portfolio - Loading...</title>
    <link rel="stylesheet" href="/css/style.css?v=<?= @filemtime(__DIR__ . '/../css/style.css') ?: '1' ?>">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90' fill='%2300ff99'>></text></svg>">
</head>
<body>
    <!-- Site Navigation Header -->
    <header class="site-header">
        <div class="container header-container">
            <div class="site-logo">
                <span class="accent">&gt;</span> JJJ.<span class="accent">dev</span>
            </div>
            <nav class="header-nav">
                <ul>
                    <li><a href="#home" class="active">Home</a></li>
                    <li><a href="#about">About</a></li>
                    <li><a href="#skills">Skills</a></li>
                    <li><a href="#projects">Projects</a></li>
                    <li><a href="#contact">Contact</a></li>
                    <li><a href="admin.php" class="admin-nav-link">Admin CMS</a></li>
                </ul>
            </nav>
        </div>
    </header>

    <!-- Hero Section -->
    <section id="home" class="section">
        <div class="binary-bg" id="binary-bg"></div>
        <div class="container hero-container-rel">
            <div class="hero grid grid-2">
                <div class="hero-content">
                    <span class="section-tag" id="hero-status">System Status: Online</span>
                    <h1 class="main-heading">
                        I'm <span id="hero-name">Jovel Joy L. Jandugan</span>, <br>
                        <span class="highlight-title" id="hero-title">Computer Science Student</span><span class="blinking-cursor">_</span>
                    </h1>
                    <p id="hero-description">
                        Building reliable web systems and efficient software solutions with modern tech stacks.
                    </p>
                    <a href="#projects" class="btn">Execute: View Projects</a>
                    <div class="hero-social-links" id="hero-social-links">
                        <a
                            href="https://github.com/jj-jandugan"
                            id="hero-social-github"
                            class="social-icon-btn"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="GitHub"
                            title="GitHub"
                        >
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M12 .5C5.65.5.5 5.65.5 12c0 5.08 3.29 9.39 7.86 10.91.58.11.79-.25.79-.56 0-.28-.01-1.02-.02-2-3.2.7-3.88-1.54-3.88-1.54-.52-1.33-1.28-1.69-1.28-1.69-1.05-.72.08-.7.08-.7 1.16.08 1.77 1.19 1.77 1.19 1.03 1.77 2.7 1.26 3.36.96.1-.75.4-1.26.73-1.55-2.55-.29-5.24-1.28-5.24-5.68 0-1.25.45-2.28 1.18-3.08-.12-.29-.51-1.46.11-3.05 0 0 .97-.31 3.17 1.18a11.02 11.02 0 0 1 5.78 0c2.2-1.49 3.16-1.18 3.16-1.18.63 1.59.23 2.76.12 3.05.74.8 1.18 1.83 1.18 3.08 0 4.41-2.69 5.38-5.26 5.67.41.36.78 1.06.78 2.14 0 1.55-.01 2.79-.01 3.17 0 .31.21.68.8.56A11.51 11.51 0 0 0 23.5 12C23.5 5.65 18.35.5 12 .5Z"/>
                            </svg>
                        </a>
                        <a
                            href="https://linkedin.com"
                            id="hero-social-linkedin"
                            class="social-icon-btn"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="LinkedIn"
                            title="LinkedIn"
                        >
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M4.98 3.5a2.49 2.49 0 1 0 0 4.98 2.49 2.49 0 0 0 0-4.98ZM2.75 9.75h4.46V21.5H2.75V9.75Zm7.25 0h4.28v1.61h.06c.6-1.13 2.05-2.32 4.22-2.32 4.51 0 5.35 2.97 5.35 6.83v5.63h-4.46v-4.99c0-1.19-.02-2.72-1.66-2.72-1.66 0-1.91 1.3-1.91 2.64v5.07H10V9.75Z"/>
                            </svg>
                        </a>
                        <a
                            href="mailto:jjjandugan0622@gmail.com"
                            id="hero-social-gmail"
                            class="social-icon-btn"
                            aria-label="Gmail"
                            title="Gmail"
                        >
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M3 4.75h18A1.75 1.75 0 0 1 22.75 6.5v11A1.75 1.75 0 0 1 21 19.25H3A1.75 1.75 0 0 1 1.25 17.5v-11A1.75 1.75 0 0 1 3 4.75Zm0 1.85v.21l9 5.95 9-5.95v-.21H3Zm18 10.9V8.81l-8.45 5.58a1 1 0 0 1-1.1 0L3 8.81v8.69h18Z"/>
                            </svg>
                        </a>
                        <a
                            href="https://facebook.com"
                            id="hero-social-facebook"
                            class="social-icon-btn"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Facebook"
                            title="Facebook"
                        >
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M13.65 21.5v-8.48h2.85l.43-3.31h-3.28V7.6c0-.96.27-1.61 1.64-1.61h1.75V3.03A23.4 23.4 0 0 0 14.49 2.9c-2.53 0-4.26 1.54-4.26 4.38v2.43H7.37v3.31h2.86v8.48h3.42Z"/>
                            </svg>
                        </a>
                    </div>
                </div>
                <div class="hero-image">
                    <div class="profile-img-wrapper">
                        <img src="/img/profile.png" alt="Profile Picture" class="profile-img" id="profile-avatar">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- About Me Section -->
    <section id="about" class="section">
        <div class="container">
            <span class="section-tag">Personal Profile</span>
            <h2 class="main-heading">About Me</h2>
            <div class="grid grid-2">
                <div class="panel-card">
                    <h3>Who I Am</h3>
                    <p id="bio-who">
                        I am a Computer Science student with an interest in web development. I enjoy learning how systems work and applying that knowledge to build practical and functional applications.
                    </p>
                </div>
                <div class="panel-card">
                    <h3>My Vision</h3>
                    <p id="bio-vision">
                        My goal is to continue improving my skills and build systems that are useful, reliable, and well-structured.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- Skills & Technology Section (Headless / Dynamically generated via API + SkillIcons) -->
    <section id="skills" class="section">
        <div class="container">
            <span class="section-tag">Tech Stack // Skills</span>
            <h2 class="main-heading">Skills &amp; Technology</h2>
            <div id="skills-container">
                <div class="panel-card empty-state-card">
                    [ FETCHING TECH STACK FROM REST API... ]
                </div>
            </div>
        </div>
    </section>

    <!-- Portfolio Projects Section (Headless / Dynamically rendered via SQL VIEW REST API) -->
    <section id="projects" class="section">
        <div class="container">
            <span class="section-tag">Deployments &amp; Builds</span>
            <h2 class="main-heading">Portfolio Projects</h2>
            <div class="grid grid-2" id="projects-container">
                <div class="panel-card empty-state-card grid-span-all">
                    [ FETCHING DEPLOYMENTS FROM SQL VIEW REST API... ]
                </div>
            </div>
        </div>
    </section>

    <!-- Establish Connection / Contact Section -->
    <section id="contact" class="section">
        <div class="container">
            <span class="section-tag">Get In Touch // Terminal</span>
            <h2 class="main-heading">Establish Connection</h2>
            <div class="grid grid-2">
                <!-- Contact info panel -->
                <div class="panel-card">
                    <span class="section-tag">Direct Channels</span>
                    <h3>Get In Touch</h3>
                    <p>Have an inquiry, collaborative project, or opportunity? Transmit a packet below or connect through direct communication lines.</p>
                    <ul class="contact-info-list">
                        <li class="contact-info-item">
                            <span class="icon">&gt;</span>
                            <span>email: <strong id="contact-email">jjjandugan0622@gmail.com</strong></span>
                        </li>
                        <li class="contact-info-item">
                            <span class="icon">&gt;</span>
                            <span>phone: <strong id="contact-phone">+63-994-7925-231</strong></span>
                        </li>
                        <li class="contact-info-item">
                            <span class="icon">&gt;</span>
                            <span>location: <strong id="contact-location">Zamboanga City, Philippines</strong></span>
                        </li>
                        <li class="contact-info-item">
                            <span class="icon">&gt;</span>
                            <span>status: <strong class="highlight-title">Open to Opportunities</strong></span>
                        </li>
                    </ul>
                    <div class="contact-channel-actions">
                        <a href="https://github.com/jj-jandugan" id="contact-github-link" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline">GitHub</a>
                        <a href="mailto:jjjandugan0622@gmail.com" id="contact-mailto-link" class="btn btn-sm">Direct Mail</a>
                    </div>
                </div>

                <!-- Contact form -->
                <div class="panel-card">
                    <form id="contact-form" class="contact-form">
                        <div class="form-group">
                            <label class="input-label" for="contact-name">Identifier // Name</label>
                            <input type="text" id="contact-name" name="name" class="terminal-input" placeholder="e.g. Alex Mercer" required>
                        </div>
                        <div class="form-group">
                            <label class="input-label" for="contact-input-email">Return Addr // Email</label>
                            <input type="email" id="contact-input-email" name="email" class="terminal-input" placeholder="e.g. alex@example.com" required>
                        </div>
                        <div class="form-group">
                            <label class="input-label" for="contact-message">Payload // Message</label>
                            <textarea id="contact-message" name="message" rows="4" class="terminal-input" placeholder="Type your message here..." required></textarea>
                        </div>
                        <button type="submit" class="btn" id="contact-submit-btn">Transmit Message</button>
                        <div class="form-status" id="contact-form-status"></div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="site-footer">
        <div class="container">
            <div class="footer-grid">
                <div>
                    <h3 class="footer-heading">Thanks for visiting</h3>
                    <p class="footer-bio-text">
                        Jovel Joy - Developer<br>
                        A student passionate about building reliable software systems and exploring modern web engineering.
                    </p>
                    <a href="#home" class="btn btn-sm btn-outline">&uarr; Back To Top</a>
                </div>
                <div>
                    <span class="section-tag">Quick Links</span>
                    <ul class="footer-links-list">
                        <li><a href="#home">&gt; Home</a></li>
                        <li><a href="#about">&gt; About</a></li>
                        <li><a href="#skills">&gt; Skills</a></li>
                        <li><a href="#projects">&gt; Projects</a></li>
                        <li><a href="admin.php">&gt; Admin CMS</a></li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <span>&copy; <span id="current-year">2026</span> Jovel Joy L. Jandugan. All rights reserved.</span>
                <span>Headless Portfolio // Vanilla JS + PHP REST API</span>
            </div>
        </div>
    </footer>

    <!-- External JavaScript Scripts Only -->
    <script src="/javascript/skill-icons.js?v=<?= @filemtime(__DIR__ . '/../javascript/skill-icons.js') ?: '1' ?>"></script>
    <script src="/javascript/main.js?v=<?= @filemtime(__DIR__ . '/../javascript/main.js') ?: '1' ?>"></script>
</body>
</html>
