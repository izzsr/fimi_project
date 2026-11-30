/**
 * FiMi (FitMind) - Client-Side DOM Validation
 * Compatible with jQuery 4.0.0 (no deprecated $.trim or .bind calls)
 */
(function ($) {
    'use strict';

    const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

    function showError($box, $textEl, message) {
        $textEl.text(message);
        $box.removeClass('is-hidden');
    }

    function clearError($box, $textEl) {
        $textEl.text('');
        $box.addClass('is-hidden');
    }

    $(function () {
        /* 1. Password Visibility Toggle */
        $(document).on('click', '.toggle-password', function () {
            const targetSelector = $(this).data('target');
            const $input = $(targetSelector);
            if ($input.length) {
                const nextType = $input.attr('type') === 'password' ? 'text' : 'password';
                $input.attr('type', nextType);
            }
        });

        /* 2. Account Registration Form (register.php - UI-02) */
        const $registerForm = $('#registerForm');
        if ($registerForm.length) {
            const $fullName = $('#full_name');
            const $email = $('#email');
            const $password = $('#password');
            const $confirmPassword = $('#confirm_password');
            const $errorBox = $('#registerErrorBox');
            const $errorText = $('#registerErrorText');

            function validateRegister(showAllErrors) {
                const nameVal = ($fullName.val() || '').trim();
                const emailVal = ($email.val() || '').trim();
                const passVal = $password.val() || '';
                const confirmVal = $confirmPassword.val() || '';

                $fullName.removeClass('is-invalid');
                $email.removeClass('is-invalid');
                $password.removeClass('is-invalid');
                $confirmPassword.removeClass('is-invalid');

                if (showAllErrors && nameVal.length < 2) {
                    $fullName.addClass('is-invalid');
                    showError($errorBox, $errorText, '[!] Please enter your full name.');
                    return false;
                }

                if (showAllErrors && !EMAIL_REGEX.test(emailVal)) {
                    $email.addClass('is-invalid');
                    showError($errorBox, $errorText, '[!] Please enter a valid email address.');
                    return false;
                }

                // Live feedback on password length / mismatch once user starts typing
                if ((passVal.length > 0 || confirmVal.length > 0 || showAllErrors) &&
                    (passVal.length < 8 || passVal !== confirmVal)) {
                    $password.addClass('is-invalid');
                    $confirmPassword.addClass('is-invalid');
                    showError($errorBox, $errorText, '[!] Password must be >= 8 characters and match confirmation.');
                    return false;
                }

                clearError($errorBox, $errorText);
                return true;
            }

            $password.add($confirmPassword).on('input blur', function () {
                validateRegister(false);
            });

            $registerForm.on('submit', function (e) {
                if (!validateRegister(true)) {
                    e.preventDefault();
                }
            });
        }

        /* 3. Public Contact & Inquiry Form (index.php & about.php - UI-01) */
        const $inquiryForm = $('#inquiryForm');
        if ($inquiryForm.length) {
            const $senderName = $('#sender_name');
            const $senderEmail = $('#sender_email');
            const $message = $('#message');
            const $inqErrorBox = $('#inquiryErrorBox');
            const $inqErrorText = $('#inquiryErrorText');

            $inquiryForm.on('submit', function (e) {
                const nameVal = ($senderName.val() || '').trim();
                const emailVal = ($senderEmail.val() || '').trim();
                const msgVal = ($message.val() || '').trim();

                $senderName.removeClass('is-invalid');
                $senderEmail.removeClass('is-invalid');
                $message.removeClass('is-invalid');

                if (nameVal === '') {
                    $senderName.addClass('is-invalid');
                    showError($inqErrorBox, $inqErrorText, 'Please enter your full name.');
                    e.preventDefault();
                    return;
                }

                if (!EMAIL_REGEX.test(emailVal)) {
                    $senderEmail.addClass('is-invalid');
                    showError($inqErrorBox, $inqErrorText, 'Please enter a valid email address.');
                    e.preventDefault();
                    return;
                }

                if (msgVal.length < 5) {
                    $message.addClass('is-invalid');
                    showError($inqErrorBox, $inqErrorText, 'Please enter an inquiry message (at least 5 characters).');
                    e.preventDefault();
                    return;
                }

                clearError($inqErrorBox, $inqErrorText);
            });
        }

        /* 4. Incomplete Quiz Submission Warning Hook (student/take_quiz.php - SDD 2.2) */
        const $quizForm = $('#quizForm');
        if ($quizForm.length) {
            $quizForm.on('submit', function (e) {
                const questionNames = new Set();
                $quizForm.find('input[type="radio"]').each(function () {
                    const name = $(this).attr('name');
                    if (name) {
                        questionNames.add(name);
                    }
                });

                let unanswered = 0;
                questionNames.forEach(function (name) {
                    if ($quizForm.find('input[name="' + name + '"]:checked').length === 0) {
                        unanswered += 1;
                    }
                });

                if (unanswered > 0) {
                    const proceed = window.confirm(
                        'You have ' + unanswered + ' unanswered question(s). Do you still want to submit your quiz attempt?'
                    );
                    if (!proceed) {
                        e.preventDefault();
                    }
                }
            });
        }


        /* 5. Account Login Form (login.php - UI-02) */
        const $loginForm = $('#loginForm');
        if ($loginForm.length) {
            const $loginEmail = $('#login_email');
            const $loginPass = $('#login_password');
            const $loginErrBox = $('#loginErrorBox');
            const $loginErrText = $('#loginErrorText');

            $loginForm.on('submit', function (e) {
                const emailVal = ($loginEmail.val() || '').trim();
                const passVal = $loginPass.val() || '';

                $loginEmail.removeClass('is-invalid');
                $loginPass.removeClass('is-invalid');

                if (!EMAIL_REGEX.test(emailVal)) {
                    $loginEmail.addClass('is-invalid');
                    showError($loginErrBox, $loginErrText, '[!] Please enter a valid email address.');
                    e.preventDefault();
                    return;
                }

                if (passVal === '') {
                    $loginPass.addClass('is-invalid');
                    showError($loginErrBox, $loginErrText, '[!] Please enter your password.');
                    e.preventDefault();
                    return;
                }

                clearError($loginErrBox, $loginErrText);
            });
        }
    });
})(jQuery);