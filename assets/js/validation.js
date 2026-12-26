/**
 * FiMi (FitMind) - Client-Side DOM Validation & M3E Interactions
 * Compatible with jQuery 4.0.0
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

    function applyTheme(theme) {
        const nextTheme = theme === 'dark' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', nextTheme);

        const metaTheme = document.querySelector('meta[name="theme-color"]');
        if (metaTheme) {
            metaTheme.setAttribute('content', nextTheme === 'dark' ? '#0d121d' : '#1a56db');
        }

        const $btn = $('#themeToggleBtn');
        if ($btn.length) {
            $btn.attr('aria-label', nextTheme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
            $btn.attr('aria-pressed', nextTheme === 'dark' ? 'true' : 'false');
        }
    }

    $(function () {
        /* 0. M3E Floating Header Scroll Elevation */
        const $siteHeader = $('#siteHeader');
        if ($siteHeader.length) {
            const syncHeaderScroll = function () {
                $siteHeader.toggleClass('is-scrolled', window.scrollY > 10);
            };
            syncHeaderScroll();
            $(window).on('scroll', syncHeaderScroll);
        }

        /* 0b. M3E Light / Dark Theme Toggle */
        applyTheme(document.documentElement.getAttribute('data-theme') || 'light');

        $(document).on('click', '#themeToggleBtn', function () {
            const current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
            const next = current === 'dark' ? 'light' : 'dark';
            applyTheme(next);
            try {
                localStorage.setItem('fimi-theme', next);
            } catch (err) {
                /* ignore storage restrictions */
            }
        });

        /* 1. Password Visibility Toggle */
        $(document).on('click', '.toggle-password', function () {
            const $btn = $(this);
            const targetSelector = $btn.data('target');
            const $input = $(targetSelector);
            if ($input.length) {
                const isMasked = $input.attr('type') === 'password';
                $input.attr('type', isMasked ? 'text' : 'password');
                $btn.attr('aria-pressed', isMasked ? 'true' : 'false');
                $btn.attr('aria-label', isMasked ? 'Hide password' : 'Show password');
            }
        });

        /* 2. Account Registration Form (register.php) */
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
                    showError($errorBox, $errorText, 'Please enter your full name.');
                    return false;
                }

                if (showAllErrors && !EMAIL_REGEX.test(emailVal)) {
                    $email.addClass('is-invalid');
                    showError($errorBox, $errorText, 'Please enter a valid email address.');
                    return false;
                }

                if ((passVal.length > 0 || confirmVal.length > 0 || showAllErrors) &&
                    (passVal.length < 8 || passVal !== confirmVal)) {
                    $password.addClass('is-invalid');
                    $confirmPassword.addClass('is-invalid');
                    showError($errorBox, $errorText, 'Password must be at least 8 characters and match confirmation.');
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

        /* 3. Account Login Form (login.php) */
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
                    showError($loginErrBox, $loginErrText, 'Please enter a valid email address.');
                    e.preventDefault();
                    return;
                }

                if (passVal === '') {
                    $loginPass.addClass('is-invalid');
                    showError($loginErrBox, $loginErrText, 'Please enter your password.');
                    e.preventDefault();
                    return;
                }

                clearError($loginErrBox, $loginErrText);
            });
        }

        /* 4. Public Contact & Inquiry Form (index.php & about.php) */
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

        /* 5. Student Revision Notes Full-Text Reader (student/view_notes.php) */
        if ($('#notesDirectoryGrid').length) {
            $(document).on('click', '.toggle-note-btn', function () {
                const $btn = $(this);
                const $card = $btn.closest('.note-card');
                const $previewBox = $card.find('.note-preview-box');
                const $fullBody = $card.find('.note-full-body');
                const shouldExpand = $fullBody.hasClass('is-hidden');

                $fullBody.toggleClass('is-hidden', !shouldExpand);
                $previewBox.toggleClass('is-hidden', shouldExpand);

                $btn.attr('aria-expanded', shouldExpand ? 'true' : 'false');
                $btn.find('span').first().html(shouldExpand ? '&uarr;' : '&rarr;');
                $btn.find('span').last().text(shouldExpand ? 'Hide Full Modular Note' : 'Read Full Modular Note');
            });
        }

        /* 6. Interactive Quiz Live Progress, Jump Pills & Validation (student/take_quiz.php) */
        const $quizForm = $('#quizForm');
        if ($quizForm.length) {
            const $quizAlert = $('#quizValidationAlert');
            const $quizAlertText = $('#quizValidationText');
            const $progressBar = $('#quizProgressBar');
            const $progressText = $('#quizProgressText');
            const $progressPct = $('#quizProgressPct');
            const $cards = $quizForm.find('.quiz-question-card');
            const totalQuestions = $cards.length;

            function syncQuizProgress(flagUnanswered) {
                let answered = 0;

                $cards.each(function () {
                    const $card = $(this);
                    const qNum = $card.data('question-number');
                    const isAnswered = $card.find('input[type="radio"]:checked').length > 0;
                    const $chip = $('.quiz-jump-chip[data-jump-target="' + qNum + '"]');

                    if (isAnswered) {
                        answered += 1;
                        $card.removeClass('is-invalid');
                        $chip.addClass('is-answered').removeClass('is-unanswered-flag');
                    } else {
                        $chip.removeClass('is-answered');
                        if (flagUnanswered) {
                            $card.addClass('is-invalid');
                            $chip.addClass('is-unanswered-flag');
                        }
                    }
                });

                const pct = totalQuestions > 0 ? Math.round((answered / totalQuestions) * 100) : 0;
                if ($progressBar.length) {
                    $progressBar.css('width', pct + '%').toggleClass('is-complete', pct === 100);
                }
                if ($progressText.length) {
                    $progressText.text(answered + ' / ' + totalQuestions + ' answered');
                }
                if ($progressPct.length) {
                    $progressPct.text(pct + '%');
                }
                if (answered === totalQuestions && totalQuestions > 0) {
                    clearError($quizAlert, $quizAlertText);
                }
            }

            syncQuizProgress(false);

            $quizForm.on('change', 'input[type="radio"]', function () {
                syncQuizProgress(false);
            });

            $(document).on('click', '.quiz-jump-chip', function () {
                const targetNum = $(this).data('jump-target');
                const $targetCard = $quizForm.find('.quiz-question-card[data-question-number="' + targetNum + '"]');
                if ($targetCard.length) {
                    $('html, body').animate({ scrollTop: $targetCard.offset().top - 96 }, 240);
                }
            });

            $('#clearQuizBtn').on('click', function () {
                $quizForm.find('input[type="radio"]').prop('checked', false);
                $cards.removeClass('is-invalid');
                $('.quiz-jump-chip').removeClass('is-answered is-unanswered-flag');
                clearError($quizAlert, $quizAlertText);
                syncQuizProgress(false);
            });

            $quizForm.on('submit', function (e) {
                const unansweredNums = [];
                $cards.each(function () {
                    const $card = $(this);
                    if ($card.find('input[type="radio"]:checked').length === 0) {
                        unansweredNums.push($card.data('question-number'));
                    }
                });

                if (unansweredNums.length > 0) {
                    e.preventDefault();
                    syncQuizProgress(true);
                    const msg = 'Please answer all questions before submitting (Unanswered: Question ' +
                        unansweredNums.join(', ') + ').';
                    showError($quizAlert, $quizAlertText, msg);

                    const $firstUnanswered = $cards.filter('.is-invalid').first();
                    if ($firstUnanswered.length) {
                        $('html, body').animate({ scrollTop: $firstUnanswered.offset().top - 96 }, 260);
                    }
                } else {
                    clearError($quizAlert, $quizAlertText);
                }
            });
        }

        /* 7. Teacher Note Authoring Validation (teacher/manage_notes.php) */
        const $noteForm = $('#noteForm');
        if ($noteForm.length) {
            const $noteErrBox = $('#noteErrorBox');
            const $noteErrText = $('#noteErrorText');

            $noteForm.on('submit', function (e) {
                const titleVal = ($('#topic_title').val() || '').trim();
                const contentVal = ($('#note_content').val() || '').trim();

                $('#topic_title, #note_content').removeClass('is-invalid');

                if (titleVal === '' || contentVal === '') {
                    if (titleVal === '') $('#topic_title').addClass('is-invalid');
                    if (contentVal === '') $('#note_content').addClass('is-invalid');
                    showError($noteErrBox, $noteErrText, 'Please fill in both the Topic Title and Revision Content.');
                    e.preventDefault();
                    return;
                }

                clearError($noteErrBox, $noteErrText);
            });
        }

        /* 8. Teacher Question Authoring Validation & Correct-Key Highlight (teacher/manage_questions.php) */
        const $questionForm = $('#questionForm');
        if ($questionForm.length) {
            const $qErrBox = $('#questionErrorBox');
            const $qErrText = $('#questionErrorText');

            $questionForm.on('change', 'input[name="correct_option"]', function () {
                $('.author-option-row').removeClass('is-correct-key');
                $(this).closest('.author-option-row').addClass('is-correct-key');
            });

            $questionForm.on('submit', function (e) {
                const qText = ($('#question_text').val() || '').trim();
                const rationale = ($('#explanation').val() || '').trim();
                let missingOption = false;

                $questionForm.find('.form-control, .author-opt-input').removeClass('is-invalid');

                $questionForm.find('.author-opt-input').each(function () {
                    if (($(this).val() || '').trim() === '') {
                        $(this).addClass('is-invalid');
                        missingOption = true;
                    }
                });

                const hasCorrectKey = $questionForm.find('input[name="correct_option"]:checked').length > 0;

                if (qText === '' || missingOption || !hasCorrectKey || rationale === '') {
                    if (qText === '') $('#question_text').addClass('is-invalid');
                    if (rationale === '') $('#explanation').addClass('is-invalid');
                    showError(
                        $qErrBox,
                        $qErrText,
                        'Please complete the question text, all four options (A-D), the correct answer key, and the explanatory rationale.'
                    );
                    e.preventDefault();
                    return;
                }

                clearError($qErrBox, $qErrText);
            });
        }

        /* 9. Confirmation Prompt for Soft-Archive Forms */
        $(document).on('submit', '.confirm-archive-form', function (e) {
            const msg = $(this).data('confirm-msg') || 'Are you sure you want to archive this item?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });
})(jQuery);