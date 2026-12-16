/**
 * SkillIcons integration utility
 * Maps technology strings to appropriate CDN icons and provides fallback handling.
 */
const TECH_ICON_MAP = {
    'c++': 'cpp',
    'cpp': 'cpp',
    'c#': 'cs',
    'csharp': 'cs',
    'c': 'c',
    'javascript': 'js',
    'js': 'js',
    'typescript': 'ts',
    'ts': 'ts',
    'python': 'py',
    'py': 'py',
    'php': 'php',
    'html': 'html',
    'html5': 'html',
    'css': 'css',
    'css3': 'css',
    'sass': 'sass',
    'scss': 'sass',
    'tailwind': 'tailwind',
    'tailwindcss': 'tailwind',
    'tailwind css': 'tailwind',
    'bootstrap': 'bootstrap',
    'react': 'react',
    'react.js': 'react',
    'reactjs': 'react',
    'vue': 'vue',
    'vue.js': 'vue',
    'vuejs': 'vue',
    'next': 'nextjs',
    'next.js': 'nextjs',
    'nextjs': 'nextjs',
    'nuxt': 'nuxtjs',
    'nuxt.js': 'nuxtjs',
    'nuxtjs': 'nuxtjs',
    'angular': 'angular',
    'svelte': 'svelte',
    'node': 'nodejs',
    'node.js': 'nodejs',
    'nodejs': 'nodejs',
    'express': 'express',
    'express.js': 'express',
    'nestjs': 'nestjs',
    'laravel': 'laravel',
    'django': 'django',
    'flask': 'flask',
    'fastapi': 'fastapi',
    'spring': 'spring',
    'spring boot': 'spring',
    'mysql': 'mysql',
    'postgres': 'postgres',
    'postgresql': 'postgres',
    'sqlite': 'sqlite',
    'mongodb': 'mongodb',
    'mongo': 'mongodb',
    'redis': 'redis',
    'firebase': 'firebase',
    'supabase': 'supabase',
    'prisma': 'prisma',
    'graphql': 'graphql',
    'docker': 'docker',
    'kubernetes': 'kubernetes',
    'k8s': 'kubernetes',
    'git': 'git',
    'github': 'github',
    'gitlab': 'gitlab',
    'bash': 'bash',
    'shell': 'bash',
    'sh': 'bash',
    'linux': 'linux',
    'ubuntu': 'ubuntu',
    'figma': 'figma',
    'vscode': 'vscode',
    'vs code': 'vscode',
    'visual studio code': 'vscode',
    'visual studio': 'visualstudio',
    'postman': 'postman',
    'android': 'androidstudio',
    'android studio': 'androidstudio',
    'android jetpack': 'androidstudio',
    'kotlin': 'kotlin',
    'java': 'java',
    'swift': 'swift',
    'dart': 'dart',
    'flutter': 'flutter',
    'rust': 'rust',
    'go': 'go',
    'golang': 'go',
    'ruby': 'ruby',
    'rails': 'rails',
    'ruby on rails': 'rails',
    'vercel': 'vercel',
    'netlify': 'netlify',
    'aws': 'aws',
    'gcp': 'gcp',
    'azure': 'azure',
    'phpmailer': 'php',
    'composer': 'php',
    'sql': 'mysql',
    'sql normalization': 'mysql'
};

function getSkillIconName(name) {
    if (!name) return 'code';
    const clean = name.trim().toLowerCase();
    if (TECH_ICON_MAP[clean]) {
        return TECH_ICON_MAP[clean];
    }
    // Remove non-alphanumeric characters
    const slug = clean.replace(/[^a-z0-9]/g, '');
    if (TECH_ICON_MAP[slug]) {
        return TECH_ICON_MAP[slug];
    }
    return slug || 'code';
}

function getSkillIconUrl(name, customIcon = '') {
    if (customIcon && customIcon.trim()) {
        const custom = customIcon.trim();
        if (custom.startsWith('http://') || custom.startsWith('https://')) {
            return custom;
        }
        return `https://skillicons.dev/icons?i=${encodeURIComponent(custom.toLowerCase())}&theme=dark`;
    }
    const iconSlug = getSkillIconName(name);
    return `https://skillicons.dev/icons?i=${encodeURIComponent(iconSlug)}&theme=dark`;
}

// Fallback generator when SkillIcons doesn't have an icon
function handleSkillIconError(imgElement, techName) {
    imgElement.onerror = null; // Prevent loop
    const initials = (techName || 'TECH')
        .split(' ')
        .map(w => w[0])
        .join('')
        .slice(0, 3)
        .toUpperCase();

    // Create inline SVG data URI as fallback
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 32 32">
        <rect width="32" height="32" rx="6" fill="#161b22" stroke="#00ff99" stroke-width="1.5"/>
        <text x="50%" y="54%" font-family="monospace" font-size="11" font-weight="bold" fill="#00ff99" dominant-baseline="middle" text-anchor="middle">${initials}</text>
    </svg>`;
    imgElement.src = 'data:image/svg+xml;utf8,' + encodeURIComponent(svg);
}

// Export for module/global environments
if (typeof window !== 'undefined') {
    window.TECH_ICON_MAP = TECH_ICON_MAP;
    window.getSkillIconName = getSkillIconName;
    window.getSkillIconUrl = getSkillIconUrl;
    window.handleSkillIconError = handleSkillIconError;
}

