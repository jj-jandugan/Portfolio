/**
 * Sentinel CMS PIN Gate Unlock Logic
 * Pure Vanilla JavaScript (Zero frameworks, zero inline scripts/styles)
 */

document.addEventListener('DOMContentLoaded', () => {
    const API_BASE = /\/api(\/|$)/.test(window.location.pathname) ? '.' : 'api';

    const unlockForm = document.getElementById('pin-unlock-form');
    const unlockInput = document.getElementById('pin-unlock-input');
    const unlockFeedback = document.getElementById('pin-unlock-feedback');
    const unlockSubmit = document.getElementById('pin-unlock-submit');

    const setGateAlert = (box, message, type = 'error') => {
        if (!box) return;
        if (!message) {
            box.textContent = '';
            box.classList.add('is-hidden');
            return;
        }
        box.textContent = message;
        box.className = `pin-gate-alert ${type}`;
    };

    // Enforce numeric-only digits (0-9) on PIN field
    document.querySelectorAll('input[data-numeric-pin]').forEach(input => {
        const maxDigits = Number(input.dataset.pinMax) || 8;
        input.addEventListener('input', () => {
            const sanitized = input.value.replace(/\D+/g, '').slice(0, maxDigits);
            if (input.value !== sanitized) {
                input.value = sanitized;
            }
        });
    });

    // Show / Hide visibility toggle button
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

    // Handle PIN Unlock Form Submission
    if (unlockForm && unlockInput) {
        unlockForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const pin = unlockInput.value.trim();

            if (!/^\d{4,8}$/.test(pin)) {
                setGateAlert(unlockFeedback, 'Please enter a valid 4 to 6 digit numeric PIN.', 'error');
                unlockInput.focus();
                return;
            }

            if (unlockSubmit) {
                unlockSubmit.disabled = true;
                unlockSubmit.textContent = 'Verifying PIN...';
            }
            setGateAlert(unlockFeedback, '');

            try {
                const res = await fetch(`${API_BASE}/pin.php`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ action: 'unlock', pin })
                });

                const json = await res.json();
                if (res.ok && json.success) {
                    setGateAlert(unlockFeedback, 'Access granted! Loading Sentinel CMS...', 'success');
                    window.location.replace(`admin.php?t=${Date.now()}`);
                    return;
                }

                setGateAlert(unlockFeedback, json.error || 'Incorrect PIN. Access denied.', 'error');
                unlockInput.select();
            } catch (err) {
                console.error('PIN unlock error:', err);
                unlockForm.submit();
                return;
            } finally {
                if (unlockSubmit) {
                    unlockSubmit.disabled = false;
                    unlockSubmit.textContent = 'Unlock Admin CMS';
                }
            }
        });
    }
});
