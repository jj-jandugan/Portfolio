/**
 * Multi-CDN Technology Icon Resolver (SkillIcons + Devicon + SimpleIcons + Monogram SVG Fallback)
 * Automatically resolves official logos for technologies missing from SkillIcons (such as XAMPP and Canva)
 * and detects empty 0x0 SVG responses so no skill pill ever displays a blank icon space.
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
    'github actions': 'githubactions',
    'gitlab': 'gitlab',
    'bash': 'bash',
    'shell': 'bash',
    'sh': 'bash',
    'powershell': 'powershell',
    'linux': 'linux',
    'ubuntu': 'ubuntu',
    'windows': 'windows',
    'figma': 'figma',
    'vscode': 'vscode',
    'vs code': 'vscode',
    'visual studio code': 'vscode',
    'visual studio': 'visualstudio',
    'intellij': 'idea',
    'intellij idea': 'idea',
    'pycharm': 'pycharm',
    'phpstorm': 'phpstorm',
    'webstorm': 'webstorm',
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
    'cloudflare': 'cloudflare',
    'heroku': 'heroku',
    'aws': 'aws',
    'gcp': 'gcp',
    'google cloud': 'gcp',
    'azure': 'azure',
    'wordpress': 'wordpress',
    'photoshop': 'ps',
    'adobe photoshop': 'ps',
    'illustrator': 'ai',
    'adobe illustrator': 'ai',
    'premiere pro': 'pr',
    'after effects': 'ae',
    'adobe xd': 'xd',
    'markdown': 'md',
    'material ui': 'materialui',
    'mui': 'materialui',
    'three.js': 'threejs',
    'dotnet': 'dotnet',
    '.net': 'dotnet',
    'phpmailer': 'php',
    'sql': 'mysql',
    'sql normalization': 'mysql'
};

// Complete set of valid SkillIcons slugs (prevents hitting skillicons.dev for unsupported slugs that return blank 0x0 SVGs)
const SKILLICONS_SUPPORTED = new Set([
    'ableton', 'activitypub', 'actix', 'adonis', 'ae', 'ai', 'aiscript', 'alpinejs', 'anaconda',
    'androidstudio', 'angular', 'ansible', 'apollo', 'apple', 'appwrite', 'arch', 'arduino',
    'astro', 'atom', 'au', 'autocad', 'aws', 'azul', 'azure', 'babel', 'bash', 'bevy',
    'bitbucket', 'blender', 'bootstrap', 'bots', 'bsd', 'bun', 'c', 'clojure', 'cloudflare',
    'cmake', 'codepen', 'coffeescript', 'cpp', 'crystal', 'cs', 'css', 'cypress', 'd3', 'dart',
    'debian', 'deno', 'devto', 'discord', 'discordjs', 'django', 'docker', 'dotnet', 'dynamodb',
    'eclipse', 'elasticsearch', 'electron', 'elixir', 'elysia', 'emacs', 'ember', 'emotion',
    'express', 'fastapi', 'fediverse', 'figma', 'firebase', 'flask', 'flutter', 'forth',
    'fortran', 'gamemakerstudio', 'gatsby', 'gcp', 'gherkin', 'git', 'github', 'githubactions',
    'gitlab', 'gmail', 'go', 'godot', 'gradle', 'grafana', 'graphql', 'gtk', 'gulp', 'haskell',
    'haxe', 'haxeflixel', 'heroku', 'hibernate', 'html', 'htmx', 'idea', 'instagram', 'ipfs',
    'java', 'jenkins', 'jest', 'jquery', 'js', 'kafka', 'kali', 'kotlin', 'ktor', 'kubernetes',
    'laravel', 'latex', 'less', 'linkedin', 'linux', 'lit', 'lua', 'mastodon', 'materialui',
    'matlab', 'maven', 'md', 'mint', 'misskey', 'mongodb', 'mongoose', 'mysql', 'neovim',
    'nestjs', 'netlify', 'nextjs', 'nginx', 'nim', 'nix', 'nodejs', 'notion', 'npm', 'nuxtjs',
    'obsidian', 'ocaml', 'octave', 'opencv', 'openshift', 'openstack', 'p5js', 'perl', 'php',
    'phpstorm', 'pinia', 'pkl', 'plan9', 'planetscale', 'pnpm', 'postgres', 'postman',
    'powershell', 'pr', 'prisma', 'processing', 'prometheus', 'ps', 'pug', 'py', 'pycharm',
    'pytorch', 'qt', 'r', 'rabbitmq', 'rails', 'raspberrypi', 'react', 'reactivex', 'redhat',
    'redis', 'redux', 'regex', 'remix', 'replit', 'rider', 'robloxstudio', 'rocket', 'rollupjs',
    'ros', 'ruby', 'rust', 'sass', 'scala', 'selenium', 'sentry', 'sequelize', 'sketchup',
    'sklearn', 'solidity', 'solidjs', 'spring', 'sqlite', 'stackoverflow', 'styledcomponents',
    'sublime', 'supabase', 'svelte', 'svg', 'swift', 'symfony', 'tailwind', 'tauri',
    'tensorflow', 'terraform', 'threejs', 'ts', 'twitter', 'ubuntu', 'unity', 'unreal', 'v',
    'vala', 'vercel', 'vim', 'visualbasic', 'visualstudio', 'vite', 'vitest', 'vscode',
    'vscodium', 'vue', 'vuetify', 'wasm', 'webflow', 'webpack', 'webstorm', 'windicss',
    'windows', 'wordpress', 'workers', 'xd', 'yarn', 'yew', 'zig'
]);

// Official multi-color Devicon SVG paths (jsDelivr CDN) for tools not in SkillIcons
const DEVICON_MAP = {
    'canva': 'canva/canva-original',
    'composer': 'composer/composer-original',
    'apache': 'apache/apache-original',
    'mariadb': 'mariadb/mariadb-original',
    'oracle': 'oracle/oracle-original',
    'pandas': 'pandas/pandas-original',
    'numpy': 'numpy/numpy-original',
    'jupyter': 'jupyter/jupyter-original',
    'jira': 'jira/jira-original',
    'trello': 'trello/trello-original',
    'slack': 'slack/slack-original',
    'storybook': 'storybook/storybook-original',
    'playwright': 'playwright/playwright-original',
    'eslint': 'eslint/eslint-original',
    'socketio': 'socketio/socketio-original',
    'socket.io': 'socketio/socketio-original',
    'ionic': 'ionic/ionic-original',
    'capacitor': 'capacitor/capacitor-original',
    'bulma': 'bulma/bulma-plain',
    'datagrip': 'datagrip/datagrip-original',
    'dbeaver': 'dbeaver/dbeaver-original',
    'putty': 'putty/putty-original',
    'json': 'json/json-original',
    'yaml': 'yaml/yaml-original',
    'xml': 'xml/xml-original',
    'xcode': 'xcode/xcode-original',
    'woocommerce': 'woocommerce/woocommerce-original',
    'Livewire': 'livewire/livewire-original',
    'livewire': 'livewire/livewire-original',
    'alpine.js': 'alpinejs/alpinejs-original'
};

// SimpleIcons slug + vibrant brand hex colors for dark-theme visibility (covers XAMPP & popular tools)
const SIMPLEICONS_BRAND_MAP = {
    'xampp': 'xampp/FB7A24',
    'phpmyadmin': 'phpmyadmin/6C78AF',
    'wamp': 'wampserver/FF2B80',
    'wampserver': 'wampserver/FF2B80',
    'laragon': 'laragon/0E83CD',
    'mamp': 'mamp/02749C',
    'render': 'render/46E3B7',
    'railway': 'railway/FFFFFF',
    'openai': 'openai/10A37F',
    'chatgpt': 'openai/10A37F',
    'claude': 'anthropic/D97757',
    'anthropic': 'anthropic/D97757',
    'gemini': 'googlegemini/8E75B2',
    'stripe': 'stripe/635BFF',
    'zapier': 'zapier/FF4F00',
    'n8n': 'n8n/EA4B71',
    'linear': 'linear/5E6AD2',
    'asana': 'asana/F06A6A',
    'clickup': 'clickup/7B68EE',
    'airtable': 'airtable/18BFFF',
    'capcut': 'capcut/FFFFFF',
    'framer': 'framer/0055FF',
    'shadcn': 'shadcnui/FFFFFF',
    'shadcnui': 'shadcnui/FFFFFF',
    'shadcn/ui': 'shadcnui/FFFFFF',
    'clerk': 'clerk/6C47FF',
    'auth0': 'auth0/EB5424',
    'resend': 'resend/FFFFFF',
    'turso': 'turso/4FF8D2',
    'neon': 'neon/00E599',
    'upstash': 'upstash/00E9A3',
    'drizzle': 'drizzle/C5F74F'
};

function getSkillIconName(name) {
    if (!name) return 'code';
    const clean = name.trim().toLowerCase();
    if (TECH_ICON_MAP[clean]) {
        return TECH_ICON_MAP[clean];
    }
    const slug = clean.replace(/[^a-z0-9]/g, '');
    if (TECH_ICON_MAP[slug]) {
        return TECH_ICON_MAP[slug];
    }
    return slug || 'code';
}

function getSkillIconUrl(name, customIcon = '') {
    if (customIcon && customIcon.trim()) {
        const custom = customIcon.trim();
        if (custom.startsWith('http://') || custom.startsWith('https://') || custom.startsWith('data:image/')) {
            return custom;
        }
        const customClean = custom.toLowerCase();
        if (SKILLICONS_SUPPORTED.has(customClean)) {
            return `https://skillicons.dev/icons?i=${encodeURIComponent(customClean)}&theme=dark`;
        }
        if (DEVICON_MAP[customClean]) {
            return `https://cdn.jsdelivr.net/gh/devicons/devicon@latest/icons/${DEVICON_MAP[customClean]}.svg`;
        }
        return `https://cdn.simpleicons.org/${encodeURIComponent(customClean)}`;
    }

    const rawClean = String(name || '').trim().toLowerCase();
    const compactSlug = rawClean.replace(/[^a-z0-9]/g, '');

    // 1. Check explicit Devicon overrides first (e.g. Canva, Composer)
    if (DEVICON_MAP[rawClean]) {
        return `https://cdn.jsdelivr.net/gh/devicons/devicon@latest/icons/${DEVICON_MAP[rawClean]}.svg`;
    }
    if (DEVICON_MAP[compactSlug]) {
        return `https://cdn.jsdelivr.net/gh/devicons/devicon@latest/icons/${DEVICON_MAP[compactSlug]}.svg`;
    }

    // 2. Check explicit SimpleIcons brand overrides (e.g. XAMPP, phpMyAdmin, Laragon)
    if (SIMPLEICONS_BRAND_MAP[rawClean]) {
        return `https://cdn.simpleicons.org/${SIMPLEICONS_BRAND_MAP[rawClean]}`;
    }
    if (SIMPLEICONS_BRAND_MAP[compactSlug]) {
        return `https://cdn.simpleicons.org/${SIMPLEICONS_BRAND_MAP[compactSlug]}`;
    }

    // 3. Check official SkillIcons supported set
    const skillIconSlug = getSkillIconName(name);
    if (SKILLICONS_SUPPORTED.has(skillIconSlug)) {
        return `https://skillicons.dev/icons?i=${encodeURIComponent(skillIconSlug)}&theme=dark`;
    }

    // 4. For any other technology not in SkillIcons, try Devicon then SimpleIcons via fallback chain
    if (compactSlug) {
        return `https://cdn.jsdelivr.net/gh/devicons/devicon@latest/icons/${encodeURIComponent(compactSlug)}/${encodeURIComponent(compactSlug)}-original.svg`;
    }

    return buildMonogramDataUri(name);
}

function buildMonogramDataUri(techName) {
    const words = String(techName || 'TECH').trim().split(/[\s./+-]+/).filter(Boolean);
    const initials = (words.length > 1
        ? words.map(w => w[0]).join('')
        : String(words[0] || 'TC').slice(0, 3)
    ).slice(0, 3).toUpperCase();

    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 32 32">
        <rect width="32" height="32" rx="6" fill="#161b22" stroke="#00ff99" stroke-width="1.5"/>
        <text x="50%" y="54%" font-family="monospace" font-size="11" font-weight="bold" fill="#00ff99" dominant-baseline="middle" text-anchor="middle">${initials}</text>
    </svg>`;
    return 'data:image/svg+xml;utf8,' + encodeURIComponent(svg);
}

/**
 * Multi-stage fallback handler when a CDN icon fails or returns an empty 0x0 SVG:
 * Devicon -> SimpleIcons -> Neon-Green Monogram SVG
 */
function handleSkillIconError(imgElement, techName) {
    if (!imgElement) return;

    const currentSrc = String(imgElement.getAttribute('src') || '');
    const compactSlug = String(techName || '').trim().toLowerCase().replace(/[^a-z0-9]/g, '');
    const stage = Number(imgElement.dataset.fallbackStage || '0');

    if (stage === 0 && compactSlug && !currentSrc.includes('cdn.simpleicons.org')) {
        imgElement.dataset.fallbackStage = '1';
        const brandEntry = SIMPLEICONS_BRAND_MAP[compactSlug] || compactSlug;
        imgElement.src = `https://cdn.simpleicons.org/${brandEntry}`;
        return;
    }

    imgElement.dataset.fallbackStage = '2';
    imgElement.onerror = null;
    imgElement.src = buildMonogramDataUri(techName);
}

/**
 * Bind both network-error and empty-0x0-SVG detection on an <img> element
 */
function attachSkillIconFallback(imgElement, techName) {
    if (!imgElement) return;
    imgElement.dataset.fallbackStage = '0';

    imgElement.addEventListener('error', () => {
        handleSkillIconError(imgElement, techName);
    });

    imgElement.addEventListener('load', () => {
        if (imgElement.naturalWidth === 0 || imgElement.naturalHeight === 0) {
            handleSkillIconError(imgElement, techName);
        }
    });
}

if (typeof window !== 'undefined') {
    window.TECH_ICON_MAP = TECH_ICON_MAP;
    window.SKILLICONS_SUPPORTED = SKILLICONS_SUPPORTED;
    window.getSkillIconName = getSkillIconName;
    window.getSkillIconUrl = getSkillIconUrl;
    window.handleSkillIconError = handleSkillIconError;
    window.attachSkillIconFallback = attachSkillIconFallback;
}
