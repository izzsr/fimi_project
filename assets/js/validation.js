/**
 * FiMi (FitMind) - Client-Side DOM Validation & Interactions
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

        /* 3. Account Login Form (login.php - UI-02) */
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

        /* 4. Public Contact & Inquiry Form (index.php & about.php - UI-01) */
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

        /* 5. Student Revision Notes Filter & Reader (student/view_notes.php - UI-03) */
        if ($('#notesDirectoryGrid').length) {
            function filterNotes() {
                const subj = $('#filterSubject').val();
                const kw = ($('#filterKeyword').val() || '').trim().toLowerCase();
                let visibleCount = 0;

                $('.note-card').each(function () {
                    const $card = $(this);
                    const cardSubj = $card.data('subject');
                    const cardText = String($card.data('search') || '');
                    const matchSubj = (subj === 'all' || cardSubj === subj);
                    const matchKw = (kw === '' || cardText.indexOf(kw) !== -1);

                    if (matchSubj && matchKw) {
                        $card.removeClass('is-hidden');
                        visibleCount += 1;
                    } else {
                        $card.addClass('is-hidden');
                    }
                });

                $('#notesCountLabel').text(visibleCount + (visibleCount === 1 ? ' modular note' : ' modular notes'));
                $('#notesFilterStatus').text(
                    (subj === 'all' ? 'All subjects' : $('#filterSubject option:selected').text()) +
                    (kw !== '' ? ' · Keyword: "' + kw + '"' : ' · No keyword filter')
                );
                $('#noNotesAlert').toggleClass('is-hidden', visibleCount > 0);
            }

            $('#applyNotesFilter').on('click', filterNotes);
            $('#filterSubject').on('change', filterNotes);
            $('#filterKeyword').on('input', filterNotes);

            $(document).on('click', '.toggle-note-btn', function () {
                const $card = $(this).closest('.note-card');
                const $fullBody = $card.find('.note-full-body');
                const isHidden = $fullBody.hasClass('is-hidden');

                $fullBody.toggleClass('is-hidden');
                $(this).find('span').last().text(isHidden ? 'Hide Full Modular Note' : 'Read Full Modular Note');
            });
        }

        /* 6. Interactive Quiz Validation & Clear Selection (student/take_quiz.php - UI-04) */
        const $quizForm = $('#quizForm');
        if ($quizForm.length) {
            const $quizAlert = $('#quizValidationAlert');
            const $quizAlertText = $('#quizValidationText');

            // Remove error highlight as soon as student picks an option
            $quizForm.on('change', 'input[type="radio"]', function () {
                $(this).closest('.quiz-question-card').removeClass('is-invalid');
            });

            // Clear all radio selections
            $('#clearQuizBtn').on('click', function () {
                $quizForm.find('input[type="radio"]').prop('checked', false);
                $quizForm.find('.quiz-question-card').removeClass('is-invalid');
                clearError($quizAlert, $quizAlertText);
            });

            // Alert & block submit if any question is unanswered
            $quizForm.on('submit', function (e) {
                const unansweredNums = [];

                $quizForm.find('.quiz-question-card').each(function () {
                    const $card = $(this);
                    const qNum = $card.data('question-number');
                    if ($card.find('input[type="radio"]:checked').length === 0) {
                        $card.addClass('is-invalid');
                        unansweredNums.push(qNum);
                    } else {
                        $card.removeClass('is-invalid');
                    }
                });

                if (unansweredNums.length > 0) {
                    e.preventDefault();
                    const msg = 'Please answer all questions before submitting (Unanswered: Question ' +
                        unansweredNums.join(', ') + ').';
                    showError($quizAlert, $quizAlertText, msg);
                    window.alert(msg);

                    const $firstUnanswered = $quizForm.find('.quiz-question-card.is-invalid').first();
                    if ($firstUnanswered.length) {
                        $('html, body').animate({ scrollTop: $firstUnanswered.offset().top - 90 }, 250);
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

        /* 8. Teacher Question Authoring Validation & Correct-Key Highlight (teacher/manage_questions.php - UI-06) */
        const $questionForm = $('#questionForm');
        if ($questionForm.length) {
            const $qErrBox = $('#questionErrorBox');
            const $qErrText = $('#questionErrorText');

            // Highlight selected correct option row green (Figma UI-06)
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
    });
})(jQuery);