/**
 * Sentinel CMS PIN Gate & Easy Forgot-PIN Recovery Logic
 * Pure Vanilla JavaScript (Zero frameworks, zero inline scripts/styles)
 */

document.addEventListener('DOMContentLoaded', () => {
    const API_BASE = /\/api(\/|$)/.test(window.location.pathname) ? '.' : 'api';
    const unlockPanel = document.getElementById('pin-unlock-panel');
    const resetPanel = document.getElementById('pin-reset-panel');
    const showResetBtn = document.getElementById('btn-show-reset-panel');
    const showUnlockBtn = document.getElementById('btn-show-unlock-panel');

    const unlockForm = document.getElementById('pin-unlock-form');
    const unlockInput = document.getElementById('pin-unlock-input');
    const unlockFeedback = document.getElementById('pin-unlock-feedback');
    const unlockSubmit = document.getElementById('pin-unlock-submit');

    const resetForm = document.getElementById('pin-reset-form');
    const resetEmail = document.getElementById('reset-admin-email');
    const resetNewPin = document.getElementById('reset-new-pin');
    const resetDefaultFlag = document.getElementById('reset-to-default-flag');
    const resetFeedback = document.getElementById('pin-reset-feedback');
    const resetSubmit = document.getElementById('pin-reset-submit');
    const resetDefaultBtn = document.getElementById('btn-reset-default-pin');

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

    // Enforce numeric-only digits (0-9) on PIN fields
    document.querySelectorAll('input[data-numeric-pin]').forEach(input => {
        input.addEventListener('input', () => {
            const sanitized = input.value.replace(/\D+/g, '').slice(0, 8);
            if (input.value !== sanitized) {
                input.value = sanitized;
            }
        });
    });

    // Show / Hide visibility toggle buttons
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

    // Switch between PIN Unlock and Forgot-PIN Reset panels
    if (showResetBtn && unlockPanel && resetPanel) {
        showResetBtn.addEventListener('click', () => {
            unlockPanel.classList.add('is-hidden');
            resetPanel.classList.remove('is-hidden');
            setGateAlert(unlockFeedback, '');
            setGateAlert(resetFeedback, '');
            if (resetEmail) resetEmail.focus();
        });
    }

    if (showUnlockBtn && unlockPanel && resetPanel) {
        showUnlockBtn.addEventListener('click', () => {
            resetPanel.classList.add('is-hidden');
            unlockPanel.classList.remove('is-hidden');
            setGateAlert(unlockFeedback, '');
            setGateAlert(resetFeedback, '');
            if (unlockInput) unlockInput.focus();
        });
    }

    // Handle PIN Unlock Form Submission
    if (unlockForm && unlockInput) {
        unlockForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const pin = unlockInput.value.trim();

            if (!/^\d{4,8}$/.test(pin)) {
                setGateAlert(unlockFeedback, 'Please enter a valid 4 to 8 digit numeric PIN.', 'error');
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
                    window.location.href = 'admin.php';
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

    // Shared Reset Request Executor (supports custom new PIN or 1-click default 1234 reset)
    const executePinReset = async (useDefaultPin) => {
        const recovery_email = resetEmail ? resetEmail.value.trim() : '';
        const new_pin = useDefaultPin ? '1234' : (resetNewPin ? resetNewPin.value.trim() : '');

        if (resetEmail && !recovery_email) {
            setGateAlert(resetFeedback, 'Please enter your PIN recovery email address.', 'error');
            resetEmail.focus();
            return;
        }

        if (!useDefaultPin && !/^\d{4,8}$/.test(new_pin)) {
            setGateAlert(resetFeedback, 'Please enter a 4 to 8 digit numeric PIN (or click Quick Reset to 1234).', 'error');
            if (resetNewPin) resetNewPin.focus();
            return;
        }

        if (resetSubmit) resetSubmit.disabled = true;
        if (resetDefaultBtn) resetDefaultBtn.disabled = true;
        setGateAlert(resetFeedback, '');

        try {
            const res = await fetch(`${API_BASE}/pin.php`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    action: 'reset_pin',
                    recovery_email,
                    new_pin,
                    reset_to_default: useDefaultPin
                })
            });

            const json = await res.json();
            if (res.ok && json.success) {
                setGateAlert(resetFeedback, json.message || 'PIN reset successful! Opening Admin CMS...', 'success');
                window.location.href = 'admin.php';
                return;
            }

            setGateAlert(resetFeedback, json.error || 'Incorrect PIN recovery email.', 'error');
        } catch (err) {
            console.error('PIN reset error:', err);
            if (resetDefaultFlag) {
                resetDefaultFlag.value = useDefaultPin ? '1' : '0';
            }
            if (resetForm) resetForm.submit();
            return;
        } finally {
            if (resetSubmit) resetSubmit.disabled = false;
            if (resetDefaultBtn) resetDefaultBtn.disabled = false;
        }
    };

    if (resetForm) {
        resetForm.addEventListener('submit', (e) => {
            e.preventDefault();
            executePinReset(false);
        });
    }

    if (resetDefaultBtn) {
        resetDefaultBtn.addEventListener('click', () => {
            executePinReset(true);
        });
    }
});
