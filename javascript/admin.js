/**
 * Admin CMS Interactivity & REST API CRUD Handler
 * Sentinel UI Theme with Multipart Image Upload and SkillIcons CDN
 */

let cmsProjectsCache = new Map();
let previewObjectUrl = null;
const CMS_API_BASE = /\/api(\/|$)/.test(window.location.pathname) ? '.' : 'api';

document.addEventListener('DOMContentLoaded', () => {
    // Clean cache-busting ?t= param after PIN unlock redirect
    if (window.history && window.history.replaceState && window.location.search.includes('t=')) {
        const cleanUrl = window.location.pathname + window.location.hash;
        window.history.replaceState(null, '', cleanUrl);
    }

    // 1. Initialize Collapsible Sidebar (> Toggle)
    initSidebarToggle();

    // 2. Load CMS Data from REST API
    loadSkillsCMS();
    loadProjectsCMS();

    // 3. Bind Event Delegation & Forms
    bindSkillsDelegation();
    bindProjectsDelegation();
    bindProfileForm();
    bindProjectForm();
    initImageUploadPreview();
    bindPinSecurityForms();
    bindLockButtons();
});

/**
 * Collapsible Sidebar -> Mini Icon Rail with Dynamic (< / >) Toggle Arrow
 */
function initSidebarToggle() {
    const layout = document.getElementById('admin-layout');
    const sidebar = document.getElementById('admin-sidebar');
    const toggleArrow = document.getElementById('sidebar-toggle-arrow');
    const toggleTriggers = document.querySelectorAll('[data-sidebar-toggle]');

    if (!layout || toggleTriggers.length === 0) return;

    const syncSidebarToggleUI = (isCollapsed) => {
        const arrowSymbol = isCollapsed ? '>' : '<';
        const labelText = isCollapsed ? 'Expand sidebar' : 'Collapse sidebar';

        if (toggleArrow) {
            toggleArrow.textContent = arrowSymbol;
        }

        toggleTriggers.forEach(btn => {
            btn.setAttribute('aria-expanded', String(!isCollapsed));
            btn.setAttribute('aria-label', labelText);
            btn.setAttribute('title', labelText);
            if (!toggleArrow || !btn.contains(toggleArrow)) {
                btn.textContent = arrowSymbol;
            }
        });

        if (sidebar) {
            sidebar.setAttribute('aria-expanded', String(!isCollapsed));
            sidebar.removeAttribute('aria-hidden');
        }
    };

    syncSidebarToggleUI(layout.classList.contains('sidebar-collapsed'));

    const toggleSidebar = () => {
        const isCollapsed = layout.classList.toggle('sidebar-collapsed');
        syncSidebarToggleUI(isCollapsed);
    };

    toggleTriggers.forEach(btn => {
        btn.addEventListener('click', toggleSidebar);
    });

    const sidebarLinks = document.querySelectorAll('.admin-sidebar-link');
    sidebarLinks.forEach(link => {
        link.addEventListener('click', () => {
            sidebarLinks.forEach(l => l.classList.remove('active'));
            link.classList.add('active');
        });
    });
}

/**
 * Load Skills from REST API into Category Pill Rows
 */
async function loadSkillsCMS() {
    const container = document.getElementById('cms-skills-container');
    if (!container) return;

    try {
        const res = await fetch(`${CMS_API_BASE}/skills.php`, { credentials: 'same-origin' });
        const json = await res.json();

        if (json.success && Array.isArray(json.data)) {
            renderSkillsPills(json.data);
            updateStat('stat-skills-count', json.data.length);
        } else {
            container.innerHTML = '<div class="cms-loading-placeholder">Failed to load skills.</div>';
        }
    } catch (err) {
        console.error('Error loading skills in CMS:', err);
        container.innerHTML = '<div class="cms-error-placeholder">Error communicating with REST API.</div>';
    }
}

/**
 * Render skills as horizontal pill rows per category without inline event handlers
 */
function renderSkillsPills(skills) {
    const container = document.getElementById('cms-skills-container');
    if (!container) return;

    const categoryOrder = [
        'PROGRAMMING LANGUAGES',
        'WEB DEVELOPMENT & FRAMEWORKS',
        'SOFTWARE & TOOLS'
    ];

    const grouped = {};
    categoryOrder.forEach(cat => {
        grouped[cat] = [];
    });

    skills.forEach(s => {
        const cat = (s.category || 'OTHER').trim();
        if (!grouped[cat]) grouped[cat] = [];
        grouped[cat].push(s);
    });

    let html = '';
    for (const [category, items] of Object.entries(grouped)) {
        const catSafe = escapeHtml(category);
        const catIdSafe = category.replace(/[^a-zA-Z0-9]/g, '_');

        html += `
        <div class="skills-category-block">
            <div class="skills-category-title">
                <span>&gt;</span>
                <span>${catSafe}</span>
                <span class="skill-cat-count">(${items.length})</span>
            </div>
            <div class="skills-pills-row" id="pills-row-${catIdSafe}">`;

        items.forEach(skill => {
            const iconUrl = getSkillIconUrl(skill.name, skill.icon);
            const safeName = escapeHtml(skill.name);

            html += `
                <div class="skill-pill" title="${safeName}">
                    <img
                        src="${iconUrl}"
                        alt="${safeName}"
                        loading="lazy"
                        data-tech-name="${safeName}"
                    >
                    <span>${safeName}</span>
                    <button
                        type="button"
                        class="skill-pill-del"
                        title="Remove ${safeName}"
                        data-action="delete-skill"
                        data-skill-id="${Number(skill.id)}"
                        data-skill-name="${safeName}"
                    >&times;</button>
                </div>`;
        });

        html += `
                <button
                    type="button"
                    class="skill-add-trigger"
                    id="add-btn-${catIdSafe}"
                    data-action="open-inline-skill"
                    data-cat-key="${catIdSafe}"
                >+ Add Skill</button>

                <div class="skill-inline-add" id="inline-add-${catIdSafe}">
                    <img id="inline-preview-${catIdSafe}" src="" class="skill-inline-preview is-hidden" alt="">
                    <input
                        type="text"
                        class="skill-inline-input"
                        id="inline-input-${catIdSafe}"
                        placeholder="e.g. Docker"
                        data-cat-key="${catIdSafe}"
                        data-category="${catSafe}"
                    >
                    <button
                        type="button"
                        class="btn btn-xs btn-solid"
                        data-action="submit-inline-skill"
                        data-cat-key="${catIdSafe}"
                        data-category="${catSafe}"
                    >Add</button>
                    <button
                        type="button"
                        class="btn btn-xs btn-outline"
                        data-action="close-inline-skill"
                        data-cat-key="${catIdSafe}"
                    >&times;</button>
                </div>
            </div>
        </div>`;
    }

    container.innerHTML = html;

    // Bind multi-CDN & empty-SVG fallback icon listeners cleanly
    container.querySelectorAll('img[data-tech-name]').forEach(img => {
        if (typeof attachSkillIconFallback === 'function') {
            attachSkillIconFallback(img, img.dataset.techName || 'TECH');
        } else {
            img.addEventListener('error', () => {
                handleSkillIconError(img, img.dataset.techName || 'TECH');
            });
        }
    });
}

/**
 * Delegated event handling for Skills section
 */
function bindSkillsDelegation() {
    const container = document.getElementById('cms-skills-container');
    if (!container) return;

    container.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;

        const action = btn.dataset.action;
        if (action === 'delete-skill') {
            const id = Number(btn.dataset.skillId);
            const name = btn.dataset.skillName || 'skill';
            deleteSkill(id, name);
        } else if (action === 'open-inline-skill') {
            openInlineSkillAdd(btn.dataset.catKey);
        } else if (action === 'close-inline-skill') {
            closeInlineSkillAdd(btn.dataset.catKey);
        } else if (action === 'submit-inline-skill') {
            submitInlineSkill(btn.dataset.catKey, btn.dataset.category);
        }
    });

    container.addEventListener('input', (e) => {
        const input = e.target.closest('.skill-inline-input');
        if (!input) return;
        previewInlineSkill(input.dataset.catKey);
    });

    container.addEventListener('keydown', (e) => {
        const input = e.target.closest('.skill-inline-input');
        if (!input) return;
        if (e.key === 'Enter') {
            e.preventDefault();
            submitInlineSkill(input.dataset.catKey, input.dataset.category);
        } else if (e.key === 'Escape') {
            closeInlineSkillAdd(input.dataset.catKey);
        }
    });
}

function openInlineSkillAdd(catIdSafe) {
    const trigger = document.getElementById(`add-btn-${catIdSafe}`);
    const box = document.getElementById(`inline-add-${catIdSafe}`);
    const input = document.getElementById(`inline-input-${catIdSafe}`);
    const preview = document.getElementById(`inline-preview-${catIdSafe}`);

    if (trigger && box && input) {
        trigger.classList.add('is-hidden');
        box.classList.add('is-open');
        input.value = '';
        if (preview) preview.classList.add('is-hidden');
        input.focus();
    }
}

function closeInlineSkillAdd(catIdSafe) {
    const trigger = document.getElementById(`add-btn-${catIdSafe}`);
    const box = document.getElementById(`inline-add-${catIdSafe}`);
    if (trigger && box) {
        box.classList.remove('is-open');
        trigger.classList.remove('is-hidden');
    }
}

function previewInlineSkill(catIdSafe) {
    const input = document.getElementById(`inline-input-${catIdSafe}`);
    const preview = document.getElementById(`inline-preview-${catIdSafe}`);
    if (!input || !preview) return;

    const val = input.value.trim();
    if (val.length > 0) {
        preview.dataset.fallbackStage = '0';
        const url = getSkillIconUrl(val);
        preview.onerror = () => handleSkillIconError(preview, val);
        preview.onload = () => {
            if (preview.naturalWidth === 0 || preview.naturalHeight === 0) {
                handleSkillIconError(preview, val);
            }
        };
        preview.src = url;
        preview.classList.remove('is-hidden');
    } else {
        preview.classList.add('is-hidden');
    }
}

async function submitInlineSkill(catIdSafe, category) {
    const input = document.getElementById(`inline-input-${catIdSafe}`);
    if (!input) return;

    const name = input.value.trim();
    if (!name) {
        showToast('Please type a technology name', 'error');
        return;
    }

    try {
        const res = await fetch(`${CMS_API_BASE}/skills.php`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name, category })
        });
        if (handleSessionLocked(res)) return;


        const data = await res.json();
        if (res.ok && data.success) {
            showToast(`Skill '${name}' inserted successfully!`);
            closeInlineSkillAdd(catIdSafe);
            loadSkillsCMS();
        } else {
            showToast(data.error || 'Failed to add skill', 'error');
        }
    } catch (err) {
        console.error(err);
        showToast('Network error while adding skill', 'error');
    }
}

async function deleteSkill(id, name) {
    if (!confirm(`Are you sure you want to delete '${name}'?`)) {
        return;
    }

    try {
        const res = await fetch(`${CMS_API_BASE}/skills.php?id=${encodeURIComponent(id)}`, {
            method: 'DELETE',
            credentials: 'same-origin'
        });
        if (handleSessionLocked(res)) return;


        const data = await res.json();
        if (res.ok && data.success) {
            showToast(`Deleted '${name}'`);
            loadSkillsCMS();
        } else {
            showToast(data.error || 'Failed to delete skill', 'error');
        }
    } catch (err) {
        console.error(err);
        showToast('Network error while deleting skill', 'error');
    }
}

/**
 * Load Projects into CMS (via api/projects.php reading v_portfolio_projects)
 */
async function loadProjectsCMS() {
    const listEl = document.getElementById('cms-projects-list');
    if (!listEl) return;

    try {
        const res = await fetch(`${CMS_API_BASE}/projects.php`, { credentials: 'same-origin' });
        const rawText = await res.text();
        let json = null;
        try {
            json = JSON.parse(rawText);
        } catch (parseErr) {
            console.error('Non-JSON response from projects API:', res.status, rawText.slice(0, 300));
            throw new Error(`Invalid JSON response (HTTP ${res.status})`);
        }

        if (json && json.success && Array.isArray(json.data)) {
            cmsProjectsCache.clear();
            json.data.forEach(p => {
                cmsProjectsCache.set(Number(p.id), p);
            });
            renderProjectsCMS(json.data);
            updateStat('stat-projects-count', json.data.length);
        } else {
            const errMsg = escapeHtml((json && json.error) || 'Failed to load projects.');
            listEl.innerHTML = `<div class="cms-error-placeholder">${errMsg}</div>`;
        }
    } catch (err) {
        console.error('Error loading projects in CMS:', err);
        listEl.innerHTML = '<div class="cms-error-placeholder">Error communicating with REST API.</div>';
    }
}

/**
 * Format stored image URL/Data URI/Stream Endpoint into a compact, readable label for CMS UI
 */
function formatImagePathLabel(rawUrl) {
    const val = String(rawUrl || '').trim();
    if (!val) return '';
    if (val.startsWith('data:image/')) {
        const match = val.match(/^data:image\/([a-zA-Z0-9+.-]+);/i);
        const ext = match && match[1] ? match[1].toUpperCase().replace('JPEG', 'JPG') : 'IMAGE';
        return `Uploaded Banner (${ext})`;
    }
    if (val.includes('project_image.php')) {
        return 'Uploaded Banner Image';
    }
    return val;
}

/**
 * Render Projects in CMS List with image thumbnail indicator
 */
function renderProjectsCMS(projects) {
    const listEl = document.getElementById('cms-projects-list');
    if (!listEl) return;

    if (projects.length === 0) {
        listEl.innerHTML = '<div class="cms-loading-placeholder">No projects recorded yet.</div>';
        return;
    }

    let html = '';
    projects.forEach(project => {
        const id = Number(project.id);
        const title = escapeHtml(project.title);
        const rawImageUrl = project.image_url ? String(project.image_url) : '';
        const imageUrl = rawImageUrl ? escapeHtml(rawImageUrl) : '';
        const imageLabel = rawImageUrl ? escapeHtml(formatImagePathLabel(rawImageUrl)) : '';

        let tagsArray = [];
        if (Array.isArray(project.tags_list)) {
            tagsArray = project.tags_list;
        } else if (typeof project.tags === 'string') {
            tagsArray = project.tags.split(',').map(t => t.trim()).filter(Boolean);
        }

        const thumbHtml = imageUrl
            ? `<img src="${imageUrl}" alt="${title}" class="project-cms-thumb" data-cms-thumb="1">`
            : `<div class="project-cms-thumb-placeholder">NO IMG</div>`;

        html += `
        <div class="project-cms-card">
            <div class="project-cms-header">
                <div class="project-cms-left">
                    ${thumbHtml}
                    <div class="project-cms-info">
                        <div class="project-cms-title">${title}</div>
                        ${imageLabel ? `<div class="project-cms-meta-path" title="${imageLabel}">${imageLabel}</div>` : ''}
                        <div class="project-cms-tags">
                            ${tagsArray.map(t => `<span class="project-cms-tag">${escapeHtml(t)}</span>`).join('')}
                        </div>
                    </div>
                </div>
                <div class="project-cms-actions">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline"
                        data-action="edit-project"
                        data-project-id="${id}"
                    >Edit</button>
                    <button
                        type="button"
                        class="btn btn-sm btn-danger"
                        data-action="delete-project"
                        data-project-id="${id}"
                        data-project-title="${title}"
                    >Delete</button>
                </div>
            </div>
        </div>`;
    });

    listEl.innerHTML = html;

    // Fallback placeholder if stored path doesn't resolve to a file on disk
    listEl.querySelectorAll('img[data-cms-thumb]').forEach(img => {
        img.addEventListener('error', () => {
            const placeholder = document.createElement('div');
            placeholder.className = 'project-cms-thumb-placeholder';
            placeholder.textContent = 'NO FILE';
            img.replaceWith(placeholder);
        }, { once: true });
    });
}

/**
 * Delegated click handlers for Edit / Delete project buttons
 */
function bindProjectsDelegation() {
    const listEl = document.getElementById('cms-projects-list');
    if (!listEl) return;

    listEl.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;

        const id = Number(btn.dataset.projectId);
        if (btn.dataset.action === 'edit-project') {
            const project = cmsProjectsCache.get(id);
            if (project) {
                populateEditProject(project);
            }
        } else if (btn.dataset.action === 'delete-project') {
            deleteProject(id, btn.dataset.projectTitle || `#${id}`);
        }
    });
}

/**
 * Client-side validation & instant thumbnail preview for <input type="file" name="project_image">
 */
function initImageUploadPreview() {
    const fileInput = document.getElementById('project-image-file');
    const removeCheckbox = document.getElementById('project-remove-img');

    if (!fileInput) return;

    fileInput.addEventListener('change', () => {
        const file = fileInput.files && fileInput.files[0];
        if (!file) {
            // Revert to existing image preview if editing
            const existingPath = document.getElementById('project-existing-img').value.trim();
            updateImagePreviewPanel(existingPath, existingPath ? 'Current stored image (kept on save)' : '', Boolean(existingPath));
            return;
        }

        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!allowedTypes.includes(file.type)) {
            showToast('Invalid file type. Please choose a JPG, PNG, WEBP, or GIF image.', 'error');
            fileInput.value = '';
            return;
        }

        const maxBytes = 5 * 1024 * 1024;
        if (file.size > maxBytes) {
            showToast('Image exceeds 5 MB limit. Please select a smaller image.', 'error');
            fileInput.value = '';
            return;
        }

        if (removeCheckbox) {
            removeCheckbox.checked = false;
        }

        if (previewObjectUrl) {
            URL.revokeObjectURL(previewObjectUrl);
        }
        previewObjectUrl = URL.createObjectURL(file);

        const sizeKb = (file.size / 1024).toFixed(1);
        updateImagePreviewPanel(
            previewObjectUrl,
            `Ready to upload to img/: ${file.name} (${sizeKb} KB)`,
            false
        );
    });
}

function updateImagePreviewPanel(src, labelText, showRemoveOption) {
    const box = document.getElementById('project-image-preview-box');
    const img = document.getElementById('project-image-preview');
    const status = document.getElementById('project-image-status');
    const pathCode = document.getElementById('project-image-path-code');
    const removeLabel = document.getElementById('remove-image-label');

    if (!box || !img) return;

    if (!src) {
        box.classList.add('is-hidden');
        img.removeAttribute('src');
        if (pathCode) pathCode.textContent = '';
        if (removeLabel) removeLabel.classList.add('is-hidden');
        return;
    }

    box.classList.remove('is-hidden');
    img.classList.remove('is-hidden');
    img.onerror = () => {
        img.classList.add('is-hidden');
    };
    img.src = src;

    if (status) {
        status.textContent = labelText || 'Project Banner Preview';
    }
    if (pathCode) {
        if (src.startsWith('blob:')) {
            pathCode.textContent = 'Pending upload';
        } else if (src.startsWith('data:image/') || src.includes('project_image.php')) {
            pathCode.textContent = formatImagePathLabel(src);
        } else {
            pathCode.textContent = src;
        }
    }
    if (removeLabel) {
        removeLabel.classList.toggle('is-hidden', !showRemoveOption);
    }
}

/**
 * Compress large raster images in the browser before upload so multipart POST bodies
 * stay small and fast under Vercel's 4.5 MB serverless request limit
 */
async function optimizeImageFileForUpload(file) {
    if (!file || file.type === 'image/gif' || file.size < 450 * 1024) {
        return file;
    }

    return new Promise((resolve) => {
        const objectUrl = URL.createObjectURL(file);
        const img = new Image();

        img.onload = () => {
            URL.revokeObjectURL(objectUrl);
            const maxWidth = 1360;
            let targetW = img.naturalWidth || img.width;
            let targetH = img.naturalHeight || img.height;

            if (!targetW || !targetH) {
                resolve(file);
                return;
            }

            if (targetW > maxWidth) {
                targetH = Math.max(1, Math.round((targetH * maxWidth) / targetW));
                targetW = maxWidth;
            }

            const canvas = document.createElement('canvas');
            canvas.width = targetW;
            canvas.height = targetH;
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                resolve(file);
                return;
            }

            ctx.drawImage(img, 0, 0, targetW, targetH);
            canvas.toBlob((blob) => {
                if (!blob || blob.size >= file.size) {
                    resolve(file);
                    return;
                }
                const baseName = file.name.replace(/\.[^.]+$/, '') || 'project_banner';
                const compressedFile = new File([blob], `${baseName}.webp`, {
                    type: 'image/webp',
                    lastModified: Date.now()
                });
                resolve(compressedFile);
            }, 'image/webp', 0.84);
        };

        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            resolve(file);
        };

        img.src = objectUrl;
    });
}

/**
 * Handle Add/Update Project Form via multipart/form-data (FormData)
 */
function bindProjectForm() {
    const form = document.getElementById('project-form');
    if (!form) return;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        const idVal = document.getElementById('project-id').value.trim();
        const title = document.getElementById('project-title').value.trim();
        const fileInput = document.getElementById('project-image-file');
        const submitBtn = document.getElementById('project-submit-btn');

        if (!title) {
            showToast('Project title is required', 'error');
            return;
        }

        const isUpdate = Boolean(idVal && parseInt(idVal, 10) > 0);
        const formData = new FormData(form);
        if (isUpdate) {
            formData.set('_method', 'PUT');
        }

        submitBtn.disabled = true;

        try {
            if (fileInput && fileInput.files && fileInput.files[0]) {
                const optimized = await optimizeImageFileForUpload(fileInput.files[0]);
                formData.set('project_image', optimized, optimized.name);
            }
            // Send POST with multipart/form-data so PHP populates $_POST and $_FILES['project_image']
            const res = await fetch(`${CMS_API_BASE}/projects.php`, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            });
            if (handleSessionLocked(res)) return;



            const data = await res.json();
            if (res.ok && data.success) {
                showToast(isUpdate ? 'Deployment updated successfully!' : 'New project deployment inserted!');
                resetProjectForm();
                toggleProjectForm(false);
                loadProjectsCMS();
            } else {
                showToast(data.error || 'Failed to save project', 'error');
            }
        } catch (err) {
            console.error(err);
            showToast('Network error while saving project', 'error');
        } finally {
            submitBtn.disabled = false;
        }
    });

    const cancelBtn = document.getElementById('project-cancel-btn');
    if (cancelBtn) {
        cancelBtn.addEventListener('click', () => {
            resetProjectForm();
            toggleProjectForm(false);
        });
    }

    const toggleBtn = document.getElementById('btn-add-project-toggle');
    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => {
            resetProjectForm();
            toggleProjectForm(true);
        });
    }
}

/**
 * Focus Mode toggle: hides #cms-projects-list while form is open
 */
function toggleProjectForm(show) {
    const wrapper = document.getElementById('project-form-wrapper');
    const toggleBtn = document.getElementById('btn-add-project-toggle');
    const projectsList = document.getElementById('cms-projects-list');

    if (wrapper) {
        wrapper.classList.toggle('is-hidden', !show);
        if (show) {
            wrapper.scrollIntoView({ behavior: 'smooth' });
        }
    }
    if (toggleBtn) {
        toggleBtn.classList.toggle('is-hidden', show);
    }
    if (projectsList) {
        projectsList.classList.toggle('is-hidden', show);
    }
}

function populateEditProject(project) {
    const existingImg = project.image_url || '';
    const isStoredDbBanner = existingImg.startsWith('data:image/') || existingImg.includes('project_image.php');

    document.getElementById('project-id').value = project.id;
    document.getElementById('project-title').value = project.title || '';
    document.getElementById('project-desc').value = project.description || '';
    document.getElementById('project-tags').value = Array.isArray(project.tags)
        ? project.tags.join(', ')
        : (project.tags || '');
    document.getElementById('project-github').value = project.github_url || '';
    document.getElementById('project-demo').value = project.demo_url || '';
    document.getElementById('project-img').value = isStoredDbBanner ? '' : existingImg;
    document.getElementById('project-existing-img').value = isStoredDbBanner ? '' : existingImg;

    const fileInput = document.getElementById('project-image-file');
    if (fileInput) fileInput.value = '';

    const removeCheckbox = document.getElementById('project-remove-img');
    if (removeCheckbox) removeCheckbox.checked = false;

    if (existingImg) {
        updateImagePreviewPanel(existingImg, 'Current stored image (leave upload empty to keep)', true);
    } else {
        updateImagePreviewPanel('', '', false);
    }

    const heading = document.getElementById('project-form-heading');
    if (heading) {
        heading.textContent = `Edit Deployment #${project.id}`;
        heading.classList.add('is-editing');
    }
    document.getElementById('project-submit-btn').textContent = 'Update Deployment';

    toggleProjectForm(true);
}

function resetProjectForm() {
    const form = document.getElementById('project-form');
    if (form) form.reset();

    document.getElementById('project-id').value = '';
    document.getElementById('project-existing-img').value = '';

    if (previewObjectUrl) {
        URL.revokeObjectURL(previewObjectUrl);
        previewObjectUrl = null;
    }
    updateImagePreviewPanel('', '', false);

    const heading = document.getElementById('project-form-heading');
    if (heading) {
        heading.textContent = 'Add New Project Deployment';
        heading.classList.remove('is-editing');
    }
    document.getElementById('project-submit-btn').textContent = 'Execute: Insert Project';
}

/**
 * Delete Project via REST API
 */
async function deleteProject(id, title) {
    if (!confirm(`Confirm deletion of project '${title}'?`)) {
        return;
    }

    try {
        const res = await fetch(`${CMS_API_BASE}/projects.php?id=${encodeURIComponent(id)}`, {
            method: 'DELETE',
            credentials: 'same-origin'
        });
        if (handleSessionLocked(res)) return;


        const data = await res.json();
        if (res.ok && data.success) {
            showToast(`Deleted deployment '${title}'`);
            loadProjectsCMS();
        } else {
            showToast(data.error || 'Failed to delete project', 'error');
        }
    } catch (err) {
        console.error(err);
        showToast('Network error while deleting project', 'error');
    }
}

/**
 * Profile Save Handler
 */
function bindProfileForm() {
    const profileForm = document.getElementById('profile-form');
    if (!profileForm) return;

    profileForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = profileForm.querySelector('button[type="submit"]');

        const payload = {
            name: document.getElementById('profile-name').value.trim(),
            title: document.getElementById('profile-title').value.trim(),
            status: document.getElementById('profile-status').value.trim(),
            hero_description: document.getElementById('profile-hero-desc').value.trim(),
            email: document.getElementById('profile-email').value.trim(),
            phone: document.getElementById('profile-phone').value.trim(),
            location: document.getElementById('profile-location').value.trim(),
            bio_who: document.getElementById('profile-who').value.trim(),
            bio_vision: document.getElementById('profile-vision').value.trim(),
            github_url: document.getElementById('profile-github') ? document.getElementById('profile-github').value.trim() : '',
            linkedin_url: document.getElementById('profile-linkedin') ? document.getElementById('profile-linkedin').value.trim() : '',
            gmail_url: document.getElementById('profile-gmail') ? document.getElementById('profile-gmail').value.trim() : '',
            facebook_url: document.getElementById('profile-facebook') ? document.getElementById('profile-facebook').value.trim() : ''
        };

        submitBtn.disabled = true;

        try {
            const res = await fetch(`${CMS_API_BASE}/profile.php`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            if (handleSessionLocked(res)) return;


            const data = await res.json();
            if (res.ok && data.success) {
                showToast('Profile configuration saved successfully!');
            } else {
                showToast(data.error || 'Failed to update profile', 'error');
            }
        } catch (err) {
            console.error(err);
            showToast('Network error updating profile', 'error');
        } finally {
            submitBtn.disabled = false;
        }
    });
}

/**
 * Handle HTTP 401 when Admin PIN session expires or is locked in another tab
 */
function handleSessionLocked(response) {
    if (response && response.status === 401) {
        showToast('Session locked. Redirecting to PIN gate...', 'error');
        setTimeout(() => {
            window.location.href = 'admin.php';
        }, 700);
        return true;
    }
    return false;
}

/**
 * Bind Lock CMS triggers (Sidebar footer & Topbar)
 */
function bindLockButtons() {
    document.querySelectorAll('[data-lock-cms]').forEach(link => {
        link.addEventListener('click', async (e) => {
            e.preventDefault();
            try {
                await fetch(`${CMS_API_BASE}/pin.php`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'lock' })
                });
            } catch (err) {
                console.error('Error locking session:', err);
            }
            window.location.href = 'admin.php';
        });
    });
}

/**
 * Bind In-Dashboard Forgot-PIN Recovery Settings & Change PIN Forms
 */
function bindPinSecurityForms() {
    document.querySelectorAll('input[data-numeric-pin]').forEach(input => {
        const maxDigits = Number(input.dataset.pinMax) || 8;
        input.addEventListener('input', () => {
            const sanitized = input.value.replace(/\D+/g, '').slice(0, maxDigits);
            if (input.value !== sanitized) {
                input.value = sanitized;
            }
        });
    });

    document.querySelectorAll('button[data-toggle-pin]').forEach(btn => {
        btn.addEventListener('click', () => {
            const targetId = btn.dataset.togglePin;
            const targetInput = targetId ? document.getElementById(targetId) : null;
            if (!targetInput) return;

            const reveal = targetInput.type === 'password';
            targetInput.type = reveal ? 'text' : 'password';
            btn.textContent = reveal ? 'Hide' : 'Show';
            targetInput.focus();
        });
    });

    const recoverySettingsForm = document.getElementById('recovery-settings-form');
    if (recoverySettingsForm) {
        recoverySettingsForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            const recEmailEl = document.getElementById('sec-recovery-email');
            const recQuestionEl = document.getElementById('sec-recovery-question');
            const recAnswerEl = document.getElementById('sec-recovery-answer');
            const recPinEl = document.getElementById('rec-current-pin');
            const saveRecBtn = document.getElementById('btn-save-recovery');
            const badge = document.getElementById('active-recovery-email-badge');
            const profileEmailEl = document.getElementById('profile-email');
            const profileGmailEl = document.getElementById('profile-gmail');

            const recovery_email = recEmailEl ? recEmailEl.value.trim() : '';
            const recovery_question = recQuestionEl ? recQuestionEl.value.trim() : '';
            const recovery_answer = recAnswerEl ? recAnswerEl.value.trim() : '';
            const current_pin = recPinEl ? recPinEl.value.trim() : '';

            const profileEmail = profileEmailEl ? profileEmailEl.value.trim().toLowerCase() : '';
            const profileGmail = profileGmailEl
                ? profileGmailEl.value.trim().replace(/^mailto:/i, '').toLowerCase()
                : '';

            if (!recovery_email) {
                showToast('Please enter an admin recovery email address.', 'error');
                if (recEmailEl) recEmailEl.focus();
                return;
            }

            if (
                (profileEmail && recovery_email.toLowerCase() === profileEmail) ||
                (profileGmail && recovery_email.toLowerCase() === profileGmail)
            ) {
                showToast('Admin recovery email must be different from your public profile email.', 'error');
                if (recEmailEl) recEmailEl.focus();
                return;
            }

            if (!recovery_question) {
                showToast('Please enter a security question prompt.', 'error');
                if (recQuestionEl) recQuestionEl.focus();
                return;
            }

            if (recovery_answer !== '' && recovery_answer.length < 3) {
                showToast('Recovery key / security answer must be at least 3 characters.', 'error');
                if (recAnswerEl) recAnswerEl.focus();
                return;
            }

            if (!current_pin) {
                showToast('Enter your current PIN to authorize recovery changes.', 'error');
                if (recPinEl) recPinEl.focus();
                return;
            }

            if (saveRecBtn) saveRecBtn.disabled = true;

            try {
                const res = await fetch(`${CMS_API_BASE}/pin.php`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'update_recovery',
                        current_pin,
                        recovery_email,
                        recovery_question,
                        recovery_answer
                    })
                });
                if (handleSessionLocked(res)) return;

                const data = await res.json();
                if (res.ok && data.success) {
                    showToast(data.message || 'Recovery settings saved!');
                    if (badge) {
                        badge.textContent = recovery_email;
                    }
                    if (recAnswerEl) recAnswerEl.value = '';
                    if (recPinEl) recPinEl.value = '';
                } else {
                    showToast(data.error || 'Failed to save recovery settings.', 'error');
                }
            } catch (err) {
                console.error(err);
                showToast('Network error saving recovery settings.', 'error');
            } finally {
                if (saveRecBtn) saveRecBtn.disabled = false;
            }
        });
    }

    const changePinForm = document.getElementById('change-pin-form');
    if (changePinForm) {
        changePinForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            const current_pin = document.getElementById('sec-current-pin').value.trim();
            const new_pin = document.getElementById('sec-new-pin').value.trim();
            const confirmInput = document.getElementById('sec-confirm-pin');
            const confirm_pin = confirmInput ? confirmInput.value.trim() : '';
            const saveBtn = document.getElementById('btn-save-pin');
            const recInput = document.getElementById('sec-recovery-email');

            if (!/^\d{4,6}$/.test(new_pin)) {
                showToast('New PIN must be 4 to 6 numeric digits (0-9).', 'error');
                return;
            }

            if (new_pin !== confirm_pin) {
                showToast('New PIN and Confirm New PIN do not match.', 'error');
                if (confirmInput) confirmInput.focus();
                return;
            }

            if (saveBtn) saveBtn.disabled = true;

            try {
                const res = await fetch(`${CMS_API_BASE}/pin.php`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'change_pin',
                        current_pin,
                        new_pin,
                        confirm_pin
                    })
                });
                if (handleSessionLocked(res)) return;

                const data = await res.json();
                if (res.ok && data.success) {
                    showToast(data.message || 'Admin PIN updated successfully!');
                    changePinForm.reset();
                } else {
                    showToast(data.error || 'Failed to update Admin PIN.', 'error');
                    if (data.error && data.error.toLowerCase().includes('recovery') && recInput) {
                        recInput.focus();
                    }
                }
            } catch (err) {
                console.error(err);
                showToast('Network error updating PIN.', 'error');
            } finally {
                if (saveBtn) saveBtn.disabled = false;
            }
        });
    }
}

function updateStat(id, val) {
    const el = document.getElementById(id);
    if (el) el.textContent = val;
}

/**
 * Toast Notification Utility
 */
function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `
        <span class="toast-arrow">&gt;</span>
        <span>${escapeHtml(message)}</span>
    `;

    container.appendChild(toast);

    setTimeout(() => {
        toast.classList.add('fade-out');
        setTimeout(() => toast.remove(), 300);
    }, 3500);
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
