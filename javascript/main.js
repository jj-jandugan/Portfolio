/**
 * Headless Portfolio Frontend Logic
 * Uses pure Vanilla JavaScript to fetch data from the PHP REST API
 * (backed by the v_portfolio_projects MySQL VIEW) and dynamically render the UI.
 */

let scrollRevealObserver = null;

document.addEventListener('DOMContentLoaded', () => {
    // 1. Initialize matrix binary background
    createBinaryBackground();

    // 2. Initialize scroll navigation tracking, smooth anchor scroll & reveal observer
    initScrollSpy();
    initSmoothAnchorScroll();
    initScrollReveal();

    // 3. Fetch and dynamically render portfolio data & SQL VIEW projects
    fetchPortfolioData();

    // 4. Initialize contact form AJAX handler
    initContactForm();

    // Set dynamic year in footer
    const yearEl = document.getElementById('current-year');
    if (yearEl) {
        yearEl.textContent = new Date().getFullYear();
    }
});

/**
 * Fetch portfolio profile/skills and projects (via api/projects.php SQL VIEW endpoint)
 */
async function fetchPortfolioData() {
    const apiBase = /\/api(\/|$)/.test(window.location.pathname) ? '.' : 'api';
    try {
        const [portfolioRes, projectsRes] = await Promise.all([
            fetch(`${apiBase}/portfolio.php`, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            }),
            fetch(`${apiBase}/projects.php`, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            })
        ]);

        if (!portfolioRes.ok) {
            throw new Error(`Portfolio API HTTP error: ${portfolioRes.status}`);
        }

        const portfolioJson = await portfolioRes.json();
        if (!portfolioJson.success || !portfolioJson.data) {
            throw new Error(portfolioJson.error || 'Failed to load portfolio data');
        }

        const portfolioData = portfolioJson.data;
        renderProfile(portfolioData.profile);
        renderSkills(portfolioData.skills);

        if (projectsRes.ok) {
            const projectsJson = await projectsRes.json();
            if (projectsJson.success && Array.isArray(projectsJson.data)) {
                renderProjects(projectsJson.data);
                return;
            }
        }

        // Fallback to consolidated payload projects list
        renderProjects(portfolioData.projects || []);
    } catch (error) {
        console.error('Error fetching portfolio data from REST API:', error);
        displayApiError('skills-container', 'Could not load skills from REST API. Please ensure your backend is running.');
        displayApiError('projects-container', 'Could not load projects from REST API. Please ensure your backend is running.');
    }
}

/**
 * Render Profile information into the DOM
 */
function renderProfile(profile) {
    if (!profile) return;

    if (profile.name) {
        document.title = `${profile.name} - ${profile.title || 'Portfolio'}`;
    }

    setElementText('hero-status', profile.status || 'System Status: Online');
    setElementText('hero-name', profile.name || 'Jovel Joy L. Jandugan');
    setElementText('hero-title', profile.title || 'Computer Science Student');

    if (profile.hero_description) {
        setElementText('hero-description', profile.hero_description);
    }

    if (profile.bio_who) {
        setElementText('bio-who', profile.bio_who);
    }
    if (profile.bio_vision) {
        setElementText('bio-vision', profile.bio_vision);
    }

    if (profile.email) {
        setElementText('contact-email', profile.email);
        const mailtoEl = document.getElementById('contact-mailto-link');
        if (mailtoEl) {
            mailtoEl.setAttribute('href', `mailto:${profile.email}`);
        }
    }
    if (profile.phone) {
        setElementText('contact-phone', profile.phone);
    }
    if (profile.location) {
        setElementText('contact-location', profile.location);
    }
    if (profile.github_url) {
        const githubEl = document.getElementById('contact-github-link');
        if (githubEl) {
            githubEl.setAttribute('href', normalizeExternalUrl(profile.github_url));
        }
    }

    // Dynamically update hero circular social media buttons
    const gmailValue = (profile.gmail_url && profile.gmail_url.trim() !== '')
        ? profile.gmail_url
        : (profile.email || '');

    updateHeroSocialButton('hero-social-github', profile.github_url, false);
    updateHeroSocialButton('hero-social-linkedin', profile.linkedin_url, false);
    updateHeroSocialButton('hero-social-gmail', gmailValue, true);
    updateHeroSocialButton('hero-social-facebook', profile.facebook_url, false);
}

/**
 * Normalize external URLs or mailto addresses and bind to hero social buttons
 */
function normalizeExternalUrl(rawValue) {
    const val = String(rawValue || '').trim();
    if (!val) return '';
    if (/^(https?:\/\/|mailto:)/i.test(val)) {
        return val;
    }
    return `https://${val}`;
}

function updateHeroSocialButton(elementId, rawValue, isEmailChannel) {
    const el = document.getElementById(elementId);
    if (!el) return;

    const clean = String(rawValue || '').trim();
    if (!clean) {
        el.classList.add('is-hidden');
        return;
    }

    el.classList.remove('is-hidden');

    if (isEmailChannel) {
        if (/^https?:\/\//i.test(clean)) {
            el.setAttribute('href', clean);
            el.setAttribute('target', '_blank');
            el.setAttribute('rel', 'noopener noreferrer');
        } else {
            const mailtoHref = /^mailto:/i.test(clean) ? clean : `mailto:${clean}`;
            el.setAttribute('href', mailtoHref);
            el.removeAttribute('target');
            el.removeAttribute('rel');
        }
    } else {
        el.setAttribute('href', normalizeExternalUrl(clean));
        el.setAttribute('target', '_blank');
        el.setAttribute('rel', 'noopener noreferrer');
    }
}

/**
 * Dynamically render the Skills & Technology section
 * Automatically converts tech string to SkillIcons logo URL
 */
function renderSkills(skillGroups) {
    const container = document.getElementById('skills-container');
    if (!container) return;

    if (!skillGroups || skillGroups.length === 0) {
        container.innerHTML = `
            <div class="panel-card empty-state-card">
                No skills configured yet. Add them in the Admin CMS.
            </div>`;
        return;
    }

    let html = '';
    skillGroups.forEach(group => {
        const categoryTitle = escapeHtml(group.category || 'General Skills');
        const items = group.items || [];

        html += `
        <div class="skill-category-group">
            <h3 class="skill-category-title">
                <span class="cat-bar"></span>
                <span>${categoryTitle}</span>
            </h3>
            <div class="skill-grid">`;

        items.forEach(skill => {
            const skillName = skill.name || '';
            const iconUrl = getSkillIconUrl(skillName, skill.icon);
            const safeName = escapeHtml(skillName);

            html += `
                <div class="skill-badge" title="${safeName}">
                    <img
                        src="${iconUrl}"
                        alt="${safeName} icon"
                        loading="lazy"
                        data-tech-name="${safeName}"
                    >
                    <span>${safeName}</span>
                </div>`;
        });

        html += `
            </div>
        </div>`;
    });

    container.innerHTML = html;

    // Bind multi-CDN & empty-SVG fallback icon handler without inline HTML attributes
    container.querySelectorAll('img[data-tech-name]').forEach(img => {
        if (typeof attachSkillIconFallback === 'function') {
            attachSkillIconFallback(img, img.dataset.techName || 'TECH');
        } else {
            img.addEventListener('error', () => {
                handleSkillIconError(img, img.dataset.techName || 'TECH');
            });
        }
    });

    // Register newly rendered skill groups & badges for smooth scroll reveal
    registerRevealTargets(
        container.querySelectorAll('.skill-category-group'),
        false
    );
    registerRevealTargets(
        container.querySelectorAll('.skill-badge'),
        true
    );
}

/**
 * Dynamically render Portfolio Projects from v_portfolio_projects VIEW data
 */
function renderProjects(projects) {
    const container = document.getElementById('projects-container');
    if (!container) return;

    if (!projects || projects.length === 0) {
        container.innerHTML = `
            <div class="panel-card empty-state-card grid-span-all">
                No projects found. Add projects in the Admin CMS.
            </div>`;
        return;
    }

    let html = '';
    projects.forEach(project => {
        const title = escapeHtml(project.title || 'Untitled Project');
        const description = escapeHtml(project.description || 'No description provided.');
        const imageUrl = project.image_url ? escapeHtml(project.image_url) : '';
        const githubUrl = project.github_url ? escapeHtml(project.github_url) : '';
        const demoUrl = project.demo_url ? escapeHtml(project.demo_url) : '';

        // Normalize tags from either tags_list array, tags array, or comma-separated tags string
        let tags = [];
        if (Array.isArray(project.tags_list)) {
            tags = project.tags_list;
        } else if (Array.isArray(project.tags)) {
            tags = project.tags;
        } else if (typeof project.tags === 'string' && project.tags.trim() !== '') {
            tags = project.tags.split(',').map(t => t.trim()).filter(Boolean);
        }

        let bannerHtml = '';
        if (imageUrl) {
            bannerHtml = `
                <div class="project-banner">
                    <img
                        src="${imageUrl}"
                        alt="${title}"
                        loading="lazy"
                        data-project-title="${title}"
                    >
                </div>`;
        } else {
            bannerHtml = `
                <div class="project-banner">
                    <div class="project-banner-fallback">
                        <span>// DEPLOYMENT SNAPSHOT</span>
                        <strong>${title}</strong>
                    </div>
                </div>`;
        }

        let tagsHtml = '';
        if (tags.length > 0) {
            tagsHtml = '<div class="project-tags">' +
                tags.map(tag => `<span>${escapeHtml(tag)}</span>`).join('') +
                '</div>';
        }

        let linksHtml = '<div class="project-links">';
        if (githubUrl) {
            linksHtml += `<a href="${githubUrl}" target="_blank" rel="noopener noreferrer" class="btn btn-sm">GitHub Repo</a>`;
        }
        if (demoUrl) {
            linksHtml += `<a href="${demoUrl}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline">Live Demo</a>`;
        }
        linksHtml += '</div>';

        html += `
            <div class="panel-card project-card">
                ${bannerHtml}
                <div class="project-body">
                    <h3>${title}</h3>
                    <p>${description}</p>
                    ${tagsHtml}
                    ${linksHtml}
                </div>
            </div>`;
    });

    container.innerHTML = html;

    // Attach banner fallback handlers cleanly via DOM listeners
    container.querySelectorAll('img[data-project-title]').forEach(img => {
        img.addEventListener('error', () => {
            const parent = img.parentElement;
            if (!parent) return;
            const fallbackTitle = escapeHtml(img.dataset.projectTitle || 'Deployment');
            parent.innerHTML = `
                <div class="project-banner-fallback">
                    <span>// DEPLOYMENT SNAPSHOT</span>
                    <strong>${fallbackTitle}</strong>
                </div>`;
        }, { once: true });
    });

    // Register newly rendered project cards for smooth scroll reveal
    registerRevealTargets(
        container.querySelectorAll('.project-card'),
        true
    );
}

/**
 * Handle Contact Form submission asynchronously
 */
function initContactForm() {
    const form = document.getElementById('contact-form');
    const statusBox = document.getElementById('contact-form-status');
    const submitBtn = document.getElementById('contact-submit-btn');

    if (!form) return;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        const name = form.querySelector('[name="name"]').value.trim();
        const email = form.querySelector('[name="email"]').value.trim();
        const message = form.querySelector('[name="message"]').value.trim();

        if (!name || !email || !message) {
            showStatus(statusBox, 'Please complete all fields.', 'error');
            return;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'Transmitting...';
        showStatus(statusBox, 'Establishing link and transmitting packet...', '');

        try {
            const apiBase = /\/api(\/|$)/.test(window.location.pathname) ? '.' : 'api';
            const response = await fetch(`${apiBase}/contact.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ name, email, message })
            });

            const result = await response.json();

            if (response.ok && result.success) {
                showStatus(statusBox, result.message || 'Message transmitted successfully! Thank you.', 'success');
                form.reset();
            } else {
                showStatus(statusBox, result.error || 'Failed to transmit message. Please try again.', 'error');
            }
        } catch (error) {
            console.error('Contact error:', error);
            showStatus(statusBox, 'Network error. Please try again later or email directly.', 'error');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Transmit Message';
        }
    });
}

function showStatus(element, message, type) {
    if (!element) return;
    element.textContent = message;
    element.className = 'form-status';
    if (type) {
        element.classList.add(type);
    }
}

/**
 * Scroll navigation spy
 */
function initScrollSpy() {
    const sections = document.querySelectorAll('section');
    const navLinks = document.querySelectorAll('.header-nav a');

    window.addEventListener('scroll', () => {
        let currentSectionId = '';
        sections.forEach(section => {
            const sectionTop = section.offsetTop;
            if (window.scrollY >= (sectionTop - 180)) {
                currentSectionId = section.getAttribute('id');
            }
        });

        navLinks.forEach(link => {
            const href = link.getAttribute('href');
            if (href === `#${currentSectionId}`) {
                link.classList.add('active');
            } else if (href && href.startsWith('#')) {
                link.classList.remove('active');
            }
        });
    });
}

/**
 * Smooth anchor scrolling for internal #section links
 */
function initSmoothAnchorScroll() {
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', (e) => {
            const targetHref = anchor.getAttribute('href');
            if (!targetHref || targetHref === '#') return;

            const targetEl = document.querySelector(targetHref);
            if (!targetEl) return;

            e.preventDefault();
            targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            if (history.pushState) {
                history.pushState(null, '', targetHref);
            }
        });
    });
}

/**
 * Scroll-reveal entrance animations via IntersectionObserver
 */
function initScrollReveal() {
    const prefersReducedMotion = window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!prefersReducedMotion && 'IntersectionObserver' in window) {
        scrollRevealObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.12,
            rootMargin: '0px 0px -40px 0px'
        });
    }

    registerRevealTargets(
        document.querySelectorAll('.hero-content, .hero-image'),
        true
    );
    registerRevealTargets(
        document.querySelectorAll('#about .section-tag, #about .main-heading, #skills .section-tag, #skills .main-heading, #projects .section-tag, #projects .main-heading, #contact .section-tag, #contact .main-heading'),
        false
    );
    registerRevealTargets(
        document.querySelectorAll('#about .panel-card, #contact .panel-card, .site-footer .footer-grid > div'),
        true
    );
}

function registerRevealTargets(nodeList, stagger) {
    if (!nodeList || nodeList.length === 0) return;

    nodeList.forEach((el, idx) => {
        el.classList.add('reveal-on-scroll');
        if (stagger) {
            const delaySlot = (idx % 4) + 1;
            el.classList.add(`reveal-delay-${delaySlot}`);
        }

        if (scrollRevealObserver) {
            scrollRevealObserver.observe(el);
        } else {
            el.classList.add('is-visible');
        }
    });
}

/**
 * Binary Rain background animation
 */
function createBinaryBackground() {
    const bg = document.getElementById('binary-bg');
    if (!bg) return;

    bg.innerHTML = '';
    const columnCount = Math.floor(window.innerWidth / 45);
    for (let i = 0; i < columnCount; i++) {
        const column = document.createElement('div');
        column.className = 'binary-column';

        const leftPos = Math.random() * 100;
        const duration = 10 + Math.random() * 15;
        const delay = Math.random() * 6;

        column.style.left = `${leftPos}%`;
        column.style.animationDuration = `${duration}s`;
        column.style.animationDelay = `-${delay}s`;

        let binaryStr = '';
        for (let j = 0; j < 35; j++) {
            binaryStr += Math.round(Math.random()) + '<br>';
        }
        column.innerHTML = binaryStr;
        bg.appendChild(column);
    }
}

// Helpers
function setElementText(id, text) {
    const el = document.getElementById(id);
    if (el) el.textContent = text;
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function displayApiError(containerId, message) {
    const container = document.getElementById(containerId);
    if (container) {
        container.innerHTML = `
            <div class="panel-card error-state-card grid-span-all">
                [ ERROR: ${escapeHtml(message)} ]
            </div>`;
    }
}
