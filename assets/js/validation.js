/**
 * FiMi (FitMind) — Client-Side Validation & Material 3 Expressive Interactions
 * Fully Compatible with jQuery 4.0.0+ (Zero External CDN Dependencies)
 * Supports variable 2–4 MCQ options, Student/Teacher/Admin portals, and WCAG 2.1 AA
 */
(function ($) {
    "use strict";

    var ACCENTS = ["blue", "emerald", "violet", "amber"];
    var ACCENT_LABELS = {
        blue: "Academic Blue",
        emerald: "Emerald Scholar",
        violet: "Violet Studio",
        amber: "Terracotta Warm"
    };
    var snackbarTimer = null;
    var lastModalTrigger = null;

    // Native replacement for jQuery.trim() (removed in jQuery 4.0.0)
    function trimStr(val) {
        return String(val == null ? "" : val).trim();
    }

    // Helper to pick the first matching field element (supports legacy & revised IDs)
    function pickField() {
        for (var i = 0; i < arguments.length; i++) {
            var $el = $(arguments[i]);
            if ($el.length) return $el.first();
        }
        return $();
    }

    function showSnackbar(message) {
        var $bar = $("#fimiSnackbar");
        if (!$bar.length) return;
        $bar.text(message).addClass("is-visible");
        clearTimeout(snackbarTimer);
        snackbarTimer = setTimeout(function () {
            $bar.removeClass("is-visible");
        }, 2800);
    }

    function showLoader(label) {
        var $ov = $("#fimiLoader");
        if (!$ov.length) return;
        if (label) $("#fimiLoaderLabel").text(label);
        $ov.removeClass("is-hidden");
    }

    function hideLoader() {
        $("#fimiLoader").addClass("is-hidden");
    }

    function setTheme(theme, silent) {
        var next = theme === "dark" ? "dark" : "light";
        document.documentElement.setAttribute("data-theme", next);
        $("#themeToggle, #themeToggleBtn")
            .attr("aria-pressed", next === "dark" ? "true" : "false")
            .attr("aria-label", next === "dark" ? "Switch to light mode" : "Switch to dark mode");
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.setAttribute("content", next === "dark" ? "#0c111c" : "#1a56db");
        try { localStorage.setItem("fimi-theme", next); } catch (e) {}
        if (!silent) showSnackbar(next === "dark" ? "Dark expressive theme active" : "Light expressive theme active");
    }

    function setAccent(accent, silent) {
        var next = ACCENTS.indexOf(accent) !== -1 ? accent : "blue";
        document.documentElement.setAttribute("data-accent", next);
        $(".palette-swatch-btn").removeClass("is-selected").attr("aria-checked", "false");
        $('.palette-swatch-btn[data-accent-choice="' + next + '"]')
            .addClass("is-selected")
            .attr("aria-checked", "true");
        try { localStorage.setItem("fimi-accent", next); } catch (e) {}
        if (!silent) showSnackbar("Palette switched to " + (ACCENT_LABELS[next] || next));
    }

    function isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email);
    }

    function clearFieldErrors($form) {
        $form.find(".is-invalid").removeClass("is-invalid").removeAttr("aria-invalid");
    }

    function flagField($field) {
        if ($field && $field.length) {
            $field.addClass("is-invalid").attr("aria-invalid", "true");
        }
    }

    function showAlert($box, $textEl, msg) {
        if ($box && $box.length) {
            if ($textEl && $textEl.length) {
                $textEl.text(msg);
            } else {
                $box.text(msg);
            }
            $box.removeClass("is-hidden").show();
            return true;
        }
        return false;
    }

    function showFormError($form, $box, $textEl, msg) {
        if (showAlert($box, $textEl, msg)) return;
        var $inline = $form.find(".js-inline-form-error");
        if (!$inline.length) {
            $inline = $('<div class="alert alert-danger js-inline-form-error" role="alert" aria-live="assertive"></div>');
            $form.prepend($inline);
        }
        $inline.text(msg).removeClass("is-hidden").show();
        showSnackbar(msg);
    }

    function clearFormError($form, $box) {
        hideAlert($box);
        $form.find(".js-inline-form-error").addClass("is-hidden").text("");
    }

    function hideAlert($box) {
        if ($box && $box.length) $box.addClass("is-hidden").hide();
    }

    function prefersReducedMotion() {
        return window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    }

    /* ----------------------------------------------------------------------
       Wavy Progress Animation (Quiz Arena)
       ---------------------------------------------------------------------- */
    var wavePhase = 0;
    var waveRaf = null;
    var lastPct = 0;

    function buildWavyPath(pct, phase) {
        var $svg = $("#quizWavySvg");
        if (!$svg.length) return;
        var width = 400;
        var midY = 11;
        var clamped = Math.max(0, Math.min(100, pct));
        var activeEnd = (width * clamped) / 100;
        var gap = clamped > 0 && clamped < 100 ? 10 : 0;
        var $track = $("#quizWavyTrack");
        var $active = $("#quizWavyPath");
        var $stop = $("#quizWavyStop");

        if ($track.length) {
            $track.attr({ x1: Math.min(width - 4, activeEnd + gap), x2: width - 4, y1: midY, y2: midY });
            $track.css("opacity", clamped >= 99.5 ? "0" : "1");
        }
        if ($stop.length) {
            $stop.attr({ cx: width - 4, cy: midY }).toggleClass("is-complete", clamped >= 100);
        }
        if (clamped <= 0) {
            $active.attr("d", "").removeClass("is-complete");
            return;
        }

        var isComplete = clamped >= 100;
        $active.toggleClass("is-complete", isComplete);
        var amp = isComplete ? 0 : Math.min(5.2, Math.sin((clamped / 100) * Math.PI) * 7 + 1.8);
        var freq = 0.14;
        var d = "";
        for (var x = 4; x <= activeEnd; x += 5) {
            d += (x === 4 ? "M" : "L") + x.toFixed(1) + " " + (midY + Math.sin(x * freq + phase) * amp).toFixed(1) + " ";
        }
        if (activeEnd > 4) {
            d += "L" + activeEnd.toFixed(1) + " " + (midY + Math.sin(activeEnd * freq + phase) * amp).toFixed(1);
        }
        $active.attr("d", d.trim());
    }

    function animateWaveLoop() {
        if (prefersReducedMotion() || lastPct <= 0 || lastPct >= 100 || !$("#quizWavySvg").length) {
            waveRaf = null;
            return;
        }
        wavePhase += 0.085;
        buildWavyPath(lastPct, wavePhase);
        waveRaf = window.requestAnimationFrame(animateWaveLoop);
    }

    function getQuizCardChip($card) {
        var qid = $card.data("qid");
        var qnum = $card.data("qnum") || $card.data("question-number");
        var $chip = qid ? $('.quiz-jump-chip[data-jump-target="qcard-' + qid + '"]') : $();
        if (!$chip.length && qnum) $chip = $('.quiz-jump-chip[data-jump-target="' + qnum + '"]');
        return $chip;
    }

    function getQuizCards() {
        return $(".question-card, .quiz-question-card, .quiz-card");
    }

    function updateQuizProgressBar() {
        var $cards = getQuizCards();
        var total = $cards.length;
        if (!total) return;

        var answered = 0;
        $cards.each(function () {
            var $card = $(this);
            var isDone = $card.find('input[type="radio"]:checked').length > 0;
            $card.toggleClass("is-answered", isDone);
            var $chip = getQuizCardChip($card);
            $chip.toggleClass("is-answered", isDone);
            if (isDone) {
                answered += 1;
                $card.removeClass("is-unanswered-error");
                $chip.removeClass("is-missing");
            }
        });

        var pct = Math.round((answered / total) * 100);
        lastPct = pct;

        // Supports both original wavy progress bar and linear progress bar markup
        var $bar = $("#quizProgressBar");
        if ($bar.attr("role") === "progressbar") {
            $bar.attr("aria-valuenow", pct);
        } else {
            $bar.css("width", pct + "%");
        }
        $("#quizProgressFill").css("width", pct + "%");
        $("#quizAnsweredCount").text(answered);
        $("#quizProgressText").text(answered + " / " + total + " answered");
        $("#quizProgressPct, #quizProgressPercent").text(pct + "%");

        buildWavyPath(pct, wavePhase);
        if (!prefersReducedMotion() && pct > 0 && pct < 100 && !waveRaf) {
            waveRaf = window.requestAnimationFrame(animateWaveLoop);
        }
    }

    /* ----------------------------------------------------------------------
       Variable 2–4 MCQ Option Authoring Helper
       ---------------------------------------------------------------------- */
    function getOptionField(letter) {
        return pickField("#option" + letter, "#option_" + letter.toLowerCase());
    }

    function getCorrectRadio(letter) {
        return pickField(
            "#correctOpt" + letter,
            '#questionForm input[name="correct_option"][value="' + letter + '"]'
        );
    }

    function syncAuthorOptionStates() {
        var $form = $("#questionForm");
        if (!$form.length) return;

        var $optC = getOptionField("C");
        var $optD = getOptionField("D");
        var optCVal = trimStr($optC.val());
        var optDVal = trimStr($optD.val());
        var $hint = $("#optionLiveHint");
        var resetNote = "";

        ["A", "B", "C", "D"].forEach(function (letter) {
            var $input = getOptionField(letter);
            var $radio = getCorrectRadio(letter);
            var $row = $radio.closest(".author-option-row");
            if (!$row.length) {
                $row = $('.author-option-row[data-option-letter="' + letter + '"]');
            }

            var isOptional = (letter === "C" || letter === "D");
            var isBlank = isOptional && trimStr($input.val()) === "";

            $radio.prop("disabled", isBlank).attr("aria-disabled", isBlank ? "true" : "false");
            $row.toggleClass("is-option-disabled", isBlank);

            if (isBlank && $radio.is(":checked")) {
                $radio.prop("checked", false);
                $row.removeClass("is-correct-key");
                resetNote = "Option " + letter + " was cleared, so its correct-answer key was unselected.";
            } else {
                $row.toggleClass("is-correct-key", $radio.is(":checked"));
            }
        });

        if ($hint.length) {
            var statusMsg = "";
            if (optCVal === "" && optDVal !== "") {
                statusMsg = "Warning: Option C is blank while Option D is filled. Fill options sequentially (A, B, then C, then D).";
            } else if (optCVal === "" && optDVal === "") {
                statusMsg = "2-option question (Options A and B).";
            } else if (optDVal === "") {
                statusMsg = "3-option question (Options A, B, and C).";
            } else {
                statusMsg = "4-option question (Options A, B, C, and D).";
            }
            $hint.text(resetNote ? (resetNote + " " + statusMsg) : statusMsg);
        }
    }

    /* ----------------------------------------------------------------------
       Universal Modal Controls (supports native <dialog> AND div .modal-backdrop)
       ---------------------------------------------------------------------- */
    function openM3eModal(modalId, triggerEl) {
        var el = document.getElementById(modalId);
        if (!el) return;

        lastModalTrigger = triggerEl || document.activeElement;
        var $el = $(el);
        clearFieldErrors($el.find("form"));
        $el.find(".alert-danger").each(function () {
            if (!trimStr($(this).text())) {
                hideAlert($(this));
            }
        });

        if (el.tagName === "DIALOG") {
            if (typeof el.showModal === "function") {
                if (!el.open) el.showModal();
            } else {
                el.setAttribute("open", "open");
            }
        } else {
            $el.removeClass("is-hidden").attr("aria-hidden", "false");
        }

        if (modalId === "questionAuthoringModal" || modalId === "questionModal") {
            syncAuthorOptionStates();
        }

        var $focusEl = $el.find("[data-autofocus], input:not([type='hidden']):not(:disabled), textarea, select").first();
        if ($focusEl.length) {
            setTimeout(function () { $focusEl.trigger("focus"); }, 40);
        }
    }

    function closeM3eModal(modalId) {
        var el = document.getElementById(modalId);
        if (!el) return;

        if (el.tagName === "DIALOG") {
            if (typeof el.close === "function") {
                if (el.open) el.close();
            } else {
                el.removeAttribute("open");
            }
        } else {
            $(el).addClass("is-hidden").attr("aria-hidden", "true");
        }

        if (lastModalTrigger && typeof lastModalTrigger.focus === "function") {
            lastModalTrigger.focus();
            lastModalTrigger = null;
        }
    }

    $(function () {
        setTheme(document.documentElement.getAttribute("data-theme") || "light", true);
        setAccent(document.documentElement.getAttribute("data-accent") || "blue", true);

        $(".m3e-ring-fill[data-target-offset]").each(function () {
            var $el = $(this);
            setTimeout(function () {
                $el.css("stroke-dashoffset", $el.attr("data-target-offset"));
            }, 90);
        });
        window.addEventListener("pageshow", hideLoader);

        // Modal open/close triggers
        $(document).on("click", "[data-modal-open]", function (e) {
            e.preventDefault();
            var targetId = String($(this).data("modal-open") || "");
            if (targetId) openM3eModal(targetId, this);
        });

        $(document).on("click", "[data-modal-close]", function (e) {
            e.preventDefault();
            var targetId = String($(this).data("modal-close") || "");
            if (targetId) closeM3eModal(targetId);
        });

        // Click on div .modal-backdrop scrim closes modal
        $(document).on("click", ".modal-backdrop", function (e) {
            if (e.target === this && this.id) {
                closeM3eModal(this.id);
            }
        });

        $("dialog.m3e-dialog--form").each(function () {
            var dlg = this;
            var cancelUrl = dlg.getAttribute("data-cancel-url");
            if (cancelUrl) {
                dlg.addEventListener("cancel", function (e) {
                    e.preventDefault();
                    window.location.href = cancelUrl;
                });
            }
            if (dlg.getAttribute("data-backdrop-close") === "true") {
                dlg.addEventListener("click", function (e) {
                    if (e.target === dlg) {
                        closeM3eModal(dlg.id);
                    }
                });
            }
            if (dlg.getAttribute("data-auto-open") === "true" && !dlg.open) {
                if (typeof dlg.showModal === "function") {
                    dlg.showModal();
                } else {
                    dlg.setAttribute("open", "open");
                }
            }
        });

        // Student Note Reader Popup Modal
        $(document).on("click", ".open-note-reader-btn", function () {
            var $btn = $(this);
            var $card = $btn.closest(".note-card");
            var sourceEl = $card.find(".note-full-source")[0];
            var bodyText = sourceEl ? (sourceEl.textContent || "") : "";
            var subjectId = String($btn.attr("data-subject-id") || "");
            var isAlt = $btn.attr("data-is-alt") === "1";

            $("#readerNoteCode").text($btn.attr("data-note-code") || "");
            $("#readerNoteTitle").text($btn.attr("data-note-title") || "Modular Revision Note");
            $("#readerNoteAuthor").text($btn.attr("data-note-author") || "");
            $("#readerNoteDate").text($btn.attr("data-note-date") || "");

            var $subBadge = $("#readerNoteSubject");
            $subBadge.text($btn.attr("data-subject-name") || "");
            $subBadge.toggleClass("badge-pill--success", isAlt);

            var contentEl = document.getElementById("readerNoteContent");
            if (contentEl) {
                contentEl.textContent = bodyText;
            }

            var $quizLink = $("#readerQuizLink");
            if ($quizLink.length) {
                $quizLink.attr("href", "take_quiz.php" + (subjectId ? "?subject_id=" + encodeURIComponent(subjectId) : ""));
            }

            var bodyWrap = document.querySelector("#noteReaderModal .m3e-dialog-body");
            if (bodyWrap) bodyWrap.scrollTop = 0;

            openM3eModal("noteReaderModal", this);
        });

        var $header = $(".site-header");
        function syncScroll() {
            if ($header.length) $header.toggleClass("is-scrolled", window.scrollY > 12);
        }
        syncScroll();
        $(window).on("scroll", syncScroll);

        $("#themeToggle, #themeToggleBtn").on("click", function () {
            setTheme(document.documentElement.getAttribute("data-theme") === "dark" ? "light" : "dark", false);
        });

        var $pBtn = $("#paletteMenuBtn");
        var $pPop = $("#palettePopover");
        $pBtn.on("click", function (e) {
            e.stopPropagation();
            var open = $pPop.hasClass("is-hidden");
            $(".m3e-split-menu").addClass("is-hidden");
            $(".m3e-split-btn").removeClass("is-open");
            $pPop.toggleClass("is-hidden", !open);
            $pBtn.attr("aria-expanded", open ? "true" : "false");
        });
        $(".palette-swatch-btn").on("click", function () {
            setAccent($(this).data("accent-choice"), false);
            $pPop.addClass("is-hidden");
            $pBtn.attr("aria-expanded", "false");
            $pBtn.trigger("focus");
        });

        $(".m3e-split-trail").on("click", function (e) {
            e.stopPropagation();
            var $wrap = $(this).closest(".m3e-split-btn");
            var open = !$wrap.hasClass("is-open");
            $(".m3e-split-btn").removeClass("is-open");
            $(".m3e-split-menu").addClass("is-hidden");
            $pPop.addClass("is-hidden");
            $pBtn.attr("aria-expanded", "false");
            $wrap.toggleClass("is-open", open);
            $wrap.find(".m3e-split-menu").toggleClass("is-hidden", !open);
            $(this).attr("aria-expanded", open ? "true" : "false");
        });

        $("#fimiFabToggle").on("click", function (e) {
            e.stopPropagation();
            var $wrap = $("#fimiFabWrap");
            var open = !$wrap.hasClass("is-open");
            $wrap.toggleClass("is-open", open);
            $(this).attr("aria-expanded", open ? "true" : "false");
        });

        function closeMenus() {
            $pPop.addClass("is-hidden");
            $pBtn.attr("aria-expanded", "false");
            $(".m3e-split-btn").removeClass("is-open");
            $(".m3e-split-menu").addClass("is-hidden");
            $(".m3e-split-trail").attr("aria-expanded", "false");
            $("#fimiFabWrap").removeClass("is-open");
            $("#fimiFabToggle").attr("aria-expanded", "false");
        }
        $(document).on("click", closeMenus);
        $pPop.add(".m3e-split-menu, #fimiFabWrap").on("click", function (e) { e.stopPropagation(); });

        $(document).on("keydown", function (e) {
            if (e.key === "Escape") {
                closeMenus();
                $(".modal-backdrop:not(.is-hidden)").each(function () {
                    if (this.id) closeM3eModal(this.id);
                });
                var $dlgWrap = $("#fimiConfirmBackdrop");
                if ($dlgWrap.length && !$dlgWrap.hasClass("is-hidden")) {
                    pendingArchiveForm = null;
                    $dlgWrap.addClass("is-hidden").attr("aria-hidden", "true");
                }
            }
        });

        $(document).on("click", "a[data-loader-label], button[data-loader-label]", function () {
            var label = $(this).data("loader-label");
            if (label) {
                showLoader(label);
                setTimeout(hideLoader, 2400);
            }
        });

        $(".toggle-password").on("click", function () {
            var raw = String($(this).data("target") || "");
            if (!raw) return;
            var $input = $(raw.charAt(0) === "#" ? raw : "#" + raw);
            if (!$input.length) return;
            var isPw = $input.attr("type") === "password";
            $input.attr("type", isPw ? "text" : "password");
            $(this).attr("aria-pressed", isPw ? "true" : "false")
                   .attr("aria-label", isPw ? "Hide password" : "Show password");
        });

        $("#password").on("input", function () {
            var val = $(this).val();
            var $bar = $("#pwStrengthBar");
            var $lbl = $("#pwStrengthLabel");
            if (!$bar.length) return;
            var score = 0;
            if (val.length >= 8) score += 1;
            if (val.length >= 12) score += 1;
            if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score += 1;
            if (/\d/.test(val) || /[^A-Za-z0-9]/.test(val)) score += 1;
            var widths = ["0%", "28%", "55%", "80%", "100%"];
            var labels = ["Minimum 8 characters required", "Weak", "Fair", "Strong", "Excellent"];
            var colors = [
                "var(--md-sys-color-error)",
                "var(--md-sys-color-error)",
                "var(--md-sys-color-warning)",
                "var(--md-sys-color-primary)",
                "var(--md-sys-color-success)"
            ];
            $bar.css({ width: widths[score], backgroundColor: colors[score] });
            $lbl.text(labels[score]);
        });

        $(".search-clear-btn").on("click", function () {
            var raw = String($(this).data("clear-target") || "");
            if (!raw) return;
            $(raw.charAt(0) === "#" ? raw : "#" + raw).val("").trigger("focus");
        });

        $(document).on("input change", ".is-invalid", function () {
            $(this).removeClass("is-invalid").removeAttr("aria-invalid");
        });

        /* ------------------------------------------------------------------
           Inquiry Form Validation (#sender_name/#inqName compatible)
           ------------------------------------------------------------------ */
        $("#inquiryForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#inquiryErrorBox");
            var $txt = $("#inquiryErrorText");
            var $name = pickField("#sender_name", "#inqName");
            var $email = pickField("#sender_email", "#inqEmail");
            var $msg = pickField("#message", "#inqMessage");

            clearFieldErrors($form);
            clearFormError($form, $err);

            var name = trimStr($name.val());
            var email = trimStr($email.val());
            var msg = trimStr($msg.val());

            if (!name || !email || !msg) {
                if (!name) flagField($name);
                if (!email) flagField($email);
                if (!msg) flagField($msg);
                showFormError($form, $err, $txt, "Please fill in your name, email address, and message before submitting.");
                e.preventDefault();
                return false;
            }
            if (!isValidEmail(email)) {
                flagField($email);
                showFormError($form, $err, $txt, "Please enter a valid email address.");
                e.preventDefault();
                return false;
            }
            if (msg.length < 10) {
                flagField($msg);
                showFormError($form, $err, $txt, "Please enter an inquiry message of at least 10 characters.");
                e.preventDefault();
                return false;
            }
            showLoader("Sending inquiry…");
            return true;
        });

        /* ------------------------------------------------------------------
           Login Form Validation (#login_email/#email compatible)
           ------------------------------------------------------------------ */
        $("#loginForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#loginErrorBox");
            var $txt = $("#loginErrorText");
            var $email = pickField("#login_email", "#email");
            var $pw = pickField("#login_password", "#password");

            clearFieldErrors($form);
            clearFormError($form, $err);

            var email = trimStr($email.val());
            var pw = String($pw.val() || "");

            if (!email || !pw) {
                if (!email) flagField($email);
                if (!pw) flagField($pw);
                showFormError($form, $err, $txt, "Please enter both your email address and password.");
                e.preventDefault();
                return false;
            }
            if (!isValidEmail(email)) {
                flagField($email);
                showFormError($form, $err, $txt, "Please enter a valid email address format.");
                e.preventDefault();
                return false;
            }
            showLoader("Signing you in…");
            return true;
        });

        /* ------------------------------------------------------------------
           Registration Form Validation
           ------------------------------------------------------------------ */
        $("#registerForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#registerErrorBox");
            var $txt = $("#registerErrorText");
            var $name = $("#full_name");
            var $email = $("#email");
            var $pw = $("#password");
            var $cpw = $("#confirm_password");

            clearFieldErrors($form);
            clearFormError($form, $err);

            var name = trimStr($name.val());
            var email = trimStr($email.val());
            var pw = String($pw.val() || "");
            var cpw = String($cpw.val() || "");

            if (!name || !email || !pw || !cpw) {
                if (!name) flagField($name);
                if (!email) flagField($email);
                if (!pw) flagField($pw);
                if (!cpw) flagField($cpw);
                showFormError($form, $err, $txt, "All fields are required to create a student account.");
                e.preventDefault();
                return false;
            }
            if (name.length < 2) {
                flagField($name);
                showFormError($form, $err, $txt, "Please enter your full name (2 to 100 characters).");
                e.preventDefault();
                return false;
            }
            if (!isValidEmail(email)) {
                flagField($email);
                showFormError($form, $err, $txt, "Please enter a valid email address format.");
                e.preventDefault();
                return false;
            }
            if (pw.length < 8) {
                flagField($pw);
                showFormError($form, $err, $txt, "Password must be at least 8 characters long.");
                e.preventDefault();
                return false;
            }
            if (!/[A-Z]/.test(pw) || !/[a-z]/.test(pw) || !/\d/.test(pw)) {
                flagField($pw);
                showFormError($form, $err, $txt, "Password must include uppercase, lowercase letters, and at least one number.");
                e.preventDefault();
                return false;
            }
            if (pw !== cpw) {
                flagField($cpw);
                showFormError($form, $err, $txt, "Password and Confirm Password do not match.");
                e.preventDefault();
                return false;
            }
            showLoader("Creating student account…");
            return true;
        });

        /* ------------------------------------------------------------------
           Student Quiz Arena (Dynamic 2, 3, or 4 Options per Question)
           ------------------------------------------------------------------ */
        if ($("#quizForm").length) {
            updateQuizProgressBar();

            $(document).on("change", '#quizForm input[type="radio"]', function () {
                var $card = $(this).closest(".question-card, .quiz-question-card, .quiz-card");
                $card.find(".option-tile, .quiz-option").removeClass("is-selected");
                $(this).closest(".option-tile, .quiz-option").addClass("is-selected");
                updateQuizProgressBar();
                if ($("#quizForm .is-unanswered-error").length === 0) {
                    clearFormError($("#quizForm"), $("#quizValidationAlert"));
                }
            });

            $(document).on("click", ".quiz-jump-chip", function () {
                var key = String($(this).data("jump-target") || "");
                var target = document.getElementById(key) ||
                    document.querySelector('[data-question-number="' + key + '"], [data-qnum="' + key + '"]');
                if (target) {
                    target.scrollIntoView({ behavior: prefersReducedMotion() ? "auto" : "smooth", block: "center" });
                }
            });

            $("#clearQuizBtn").on("click", function () {
                $('#quizForm input[type="radio"]').prop("checked", false);
                $("#quizForm .option-tile, #quizForm .quiz-option").removeClass("is-selected");
                getQuizCards().removeClass("is-answered is-unanswered-error");
                $(".quiz-jump-chip").removeClass("is-answered is-missing");
                clearFormError($("#quizForm"), $("#quizValidationAlert"));
                updateQuizProgressBar();
                showSnackbar("Selections cleared");
            });

            $("#quizForm").on("submit", function (e) {
                var $form = $(this);
                var missing = [];
                getQuizCards().each(function (idx) {
                    var $card = $(this);
                    var $chip = getQuizCardChip($card);
                    if ($card.find('input[type="radio"]:checked').length === 0) {
                        $card.addClass("is-unanswered-error");
                        $chip.addClass("is-missing");
                        missing.push({
                            num: $card.data("qnum") || $card.data("question-number") || (idx + 1),
                            el: this
                        });
                    }
                });
                if (missing.length > 0) {
                    e.preventDefault();
                    showFormError(
                        $form,
                        $("#quizValidationAlert"),
                        $("#quizValidationText"),
                        "Please answer every question before submitting. Unanswered: Question " +
                            missing.map(function (m) { return "#" + m.num; }).join(", ") + "."
                    );
                    missing[0].el.scrollIntoView({ behavior: prefersReducedMotion() ? "auto" : "smooth", block: "center" });
                    return false;
                }
                showLoader("Grading your assessment…");
                return true;
            });
        }

        /* ------------------------------------------------------------------
           Teacher Revision Note Form Validation
           ------------------------------------------------------------------ */
        $("#noteForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#noteErrorBox");
            var $txt = $("#noteErrorText");
            var $sid = pickField("#note_subject", "#noteSubject");
            var $title = pickField("#topic_title", "#noteTitle");
            var $content = pickField("#note_content", "#noteContent");

            clearFieldErrors($form);
            clearFormError($form, $err);

            var sid = $sid.val();
            var title = trimStr($title.val());
            var content = trimStr($content.val());

            if (!sid || !title || !content) {
                if (!sid) flagField($sid);
                if (!title) flagField($title);
                if (!content) flagField($content);
                showFormError($form, $err, $txt, "Please select a subject and enter both a Topic Title and Revision Content.");
                e.preventDefault();
                return false;
            }
            if (title.length < 3 || title.length > 200) {
                flagField($title);
                showFormError($form, $err, $txt, "Topic title must be between 3 and 200 characters.");
                e.preventDefault();
                return false;
            }
            if (content.length < 10) {
                flagField($content);
                showFormError($form, $err, $txt, "Revision content must be at least 10 characters long.");
                e.preventDefault();
                return false;
            }
            showLoader("Saving revision note…");
            return true;
        });

        /* ------------------------------------------------------------------
           Teacher MCQ Authoring Form (Supports 2, 3, or 4 Answer Options)
           ------------------------------------------------------------------ */
        if ($("#questionForm").length) {
            syncAuthorOptionStates();

            $(document).on("input", "#questionForm .author-option-input, #questionForm .author-opt-input", function () {
                syncAuthorOptionStates();
            });

            $(document).on("change", '#questionForm input[name="correct_option"]', function () {
                $("#questionForm .author-option-row").removeClass("is-correct-key");
                $(this).closest(".author-option-row").addClass("is-correct-key");
            });

            $("#questionForm").on("submit", function (e) {
                var $form = $(this);
                var $err = $("#questionErrorBox");
                var $txt = $("#questionErrorText");
                var $subj = pickField("#q_subject", "#qSubject");
                var $prompt = pickField("#question_text", "#qText");
                var $exp = pickField("#explanation", "#qExplanation");

                var fields = {
                    A: getOptionField("A"),
                    B: getOptionField("B"),
                    C: getOptionField("C"),
                    D: getOptionField("D")
                };
                var vals = {
                    A: trimStr(fields.A.val()),
                    B: trimStr(fields.B.val()),
                    C: trimStr(fields.C.val()),
                    D: trimStr(fields.D.val())
                };

                clearFieldErrors($form);
                clearFormError($form, $err);

                var subjVal = $subj.val();
                var promptVal = trimStr($prompt.val());
                var expVal = trimStr($exp.val());
                var selectedKey = String($('input[name="correct_option"]:checked', $form).val() || "").toUpperCase();

                if (!subjVal) {
                    flagField($subj);
                    showFormError($form, $err, $txt, "Please select a subject track.");
                    e.preventDefault();
                    return false;
                }
                if (promptVal.length < 5) {
                    flagField($prompt);
                    showFormError($form, $err, $txt, "Question prompt must be at least 5 characters long.");
                    e.preventDefault();
                    return false;
                }
                if (vals.A === "" || vals.B === "") {
                    if (vals.A === "") flagField(fields.A);
                    if (vals.B === "") flagField(fields.B);
                    showFormError($form, $err, $txt, "Options A and B are required. Every MCQ must have at least 2 answer options.");
                    e.preventDefault();
                    return false;
                }
                if (vals.C === "" && vals.D !== "") {
                    flagField(fields.C);
                    showFormError($form, $err, $txt, "Option C cannot be left blank when Option D is filled. Please fill options sequentially (A, B, then C, then D).");
                    e.preventDefault();
                    return false;
                }

                var letters = ["A", "B", "C", "D"];
                var seen = [];
                for (var i = 0; i < letters.length; i++) {
                    var k = letters[i];
                    if (vals[k].length > 255) {
                        flagField(fields[k]);
                        showFormError($form, $err, $txt, "Option " + k + " must be 255 characters or fewer.");
                        e.preventDefault();
                        return false;
                    }
                    if (vals[k] !== "") {
                        var norm = vals[k].toLowerCase();
                        if (seen.indexOf(norm) !== -1) {
                            flagField(fields[k]);
                            showFormError($form, $err, $txt, "Duplicate answer options are not allowed. Give each option distinct text.");
                            e.preventDefault();
                            return false;
                        }
                        seen.push(norm);
                    }
                }

                if (!selectedKey || !vals[selectedKey]) {
                    showFormError($form, $err, $txt, "Please select a correct answer key pointing to a non-blank option.");
                    e.preventDefault();
                    return false;
                }
                if (expVal.length < 5) {
                    flagField($exp);
                    showFormError($form, $err, $txt, "Please provide an explanation of at least 5 characters for student feedback.");
                    e.preventDefault();
                    return false;
                }

                showLoader("Saving question…");
                return true;
            });
        }

        /* ------------------------------------------------------------------
           Archive Confirmation Dialog (native <dialog> AND div backdrop)
           ------------------------------------------------------------------ */
        var pendingArchiveForm = null;
        var dialogEl = document.getElementById("fimiConfirmDialog");
        var backdropEl = document.getElementById("fimiConfirmBackdrop");

        $(document).on("submit", ".confirm-archive-form", function (e) {
            var form = this;
            if (form.dataset.m3eConfirmed === "1") {
                showLoader("Archiving record…");
                return true;
            }
            var msg = $(form).data("confirm-msg") ||
                ("Archive \"" + ($(form).data("item-label") || "this record") + "\"? It will be hidden from active students.");

            if (dialogEl && dialogEl.tagName === "DIALOG" && typeof dialogEl.showModal === "function") {
                e.preventDefault();
                pendingArchiveForm = form;
                $("#fimiConfirmMessage").text(msg);
                dialogEl.showModal();
                return false;
            }
            if (backdropEl) {
                e.preventDefault();
                pendingArchiveForm = form;
                $("#fimiConfirmMessage").text(msg);
                $(backdropEl).removeClass("is-hidden").attr("aria-hidden", "false");
                $("#fimiConfirmCancel").trigger("focus");
                return false;
            }
            if (!window.confirm(msg)) {
                e.preventDefault();
                return false;
            }
            return true;
        });

        $("#fimiConfirmCancel").on("click", function () {
            pendingArchiveForm = null;
            if (dialogEl && dialogEl.tagName === "DIALOG" && dialogEl.open) dialogEl.close();
            if (backdropEl) $(backdropEl).addClass("is-hidden").attr("aria-hidden", "true");
        });

        $("#fimiConfirmAccept").on("click", function () {
            if (!pendingArchiveForm) return;
            var form = pendingArchiveForm;
            pendingArchiveForm = null;
            form.dataset.m3eConfirmed = "1";
            if (dialogEl && dialogEl.tagName === "DIALOG" && dialogEl.open) dialogEl.close();
            if (backdropEl) $(backdropEl).addClass("is-hidden").attr("aria-hidden", "true");
            form.submit();
        });

        /* ------------------------------------------------------------------
           Teacher Note Preview Modal (Safe DOM textContent binding)
           ------------------------------------------------------------------ */
        $(document).on("click", ".js-teacher-preview-note", function () {
            var $btn = $(this);
            var $row = $btn.closest("tr");
            var srcEl = $row.find(".js-note-source")[0];
            var bodyText = srcEl ? (srcEl.textContent || "") : "";
            var updated = String($btn.attr("data-note-updated") || "");
            var posted = String($btn.attr("data-note-date") || "");
            var editUrl = String($btn.attr("data-edit-url") || "");
            var isAlt = $btn.attr("data-is-alt") === "1";

            $("#tPreviewNoteCode").text($btn.attr("data-note-code") || "");
            $("#tPreviewNoteTitle").text($btn.attr("data-note-title") || "Revision Note Preview");
            $("#tPreviewNoteAuthor").text($btn.attr("data-note-author") || "");
            $("#tPreviewNoteDate").text(
                updated ? ("Posted " + posted + " · Updated " + updated) : ("Posted " + posted)
            );

            var $sub = $("#tPreviewNoteSubject");
            $sub.text($btn.attr("data-subject-name") || "").toggleClass("badge-pill--success", isAlt);

            var contentEl = document.getElementById("tPreviewNoteContent");
            if (contentEl) {
                contentEl.textContent = bodyText;
            }

            var $editLink = $("#tPreviewEditLink");
            if (editUrl) {
                $editLink.attr("href", editUrl).removeClass("is-hidden");
            } else {
                $editLink.attr("href", "#").addClass("is-hidden");
            }

            var bodyWrap = document.querySelector("#teacherNotePreviewModal .m3e-dialog-body");
            if (bodyWrap) bodyWrap.scrollTop = 0;

            openM3eModal("teacherNotePreviewModal", this);
        });

        /* ------------------------------------------------------------------
           Teacher Question Preview Modal (Safe DOM textContent binding)
           ------------------------------------------------------------------ */
        $(document).on("click", ".js-teacher-preview-question", function () {
            var $row = $(this).closest("tr");
            var $src = $row.find(".js-question-source");
            if (!$src.length) return;

            var code = String($src.attr("data-q-code") || "");
            var subject = String($src.attr("data-subject-name") || "");
            var isAlt = $src.attr("data-is-alt") === "1";
            var correctKey = String($src.attr("data-correct-key") || "");
            var editUrl = String($src.attr("data-edit-url") || "");

            $("#qPreviewCode").text(code);
            $("#qPreviewSubject").text(subject).toggleClass("badge-pill--success", isAlt);
            $("#qPreviewKey").text("Correct Key: " + correctKey);
            $("#qPreviewPrompt").text($src.find(".js-q-prompt").text() || "");
            $("#qPreviewExplanation").text($src.find(".js-q-explanation").text() || "");

            var optListEl = document.getElementById("qPreviewOptions");
            if (optListEl) {
                optListEl.textContent = "";
                $src.find(".js-q-opt").each(function () {
                    var key = String($(this).attr("data-opt-key") || "");
                    var text = $(this).text() || "";

                    var li = document.createElement("li");
                    li.className = "preview-option-item" + (key === correctKey ? " preview-option-item--correct" : "");

                    var keyBadge = document.createElement("span");
                    keyBadge.className = "option-key";
                    keyBadge.textContent = key;

                    var textSpan = document.createElement("span");
                    textSpan.className = "option-text";
                    textSpan.textContent = text;

                    li.appendChild(keyBadge);
                    li.appendChild(textSpan);

                    if (key === correctKey) {
                        var tag = document.createElement("span");
                        tag.className = "badge-pill badge-pill--success";
                        tag.textContent = "Correct";
                        li.appendChild(tag);
                    }

                    optListEl.appendChild(li);
                });
            }

            var $editLink = $("#qPreviewEditLink");
            if (editUrl) {
                $editLink.attr("href", editUrl).removeClass("is-hidden");
            } else {
                $editLink.attr("href", "#").addClass("is-hidden");
            }

            var bodyWrap = document.querySelector("#teacherQuestionPreviewModal .m3e-dialog-body");
            if (bodyWrap) bodyWrap.scrollTop = 0;

            openM3eModal("teacherQuestionPreviewModal", this);
        });

        /* ------------------------------------------------------------------
           Student Quiz Arena: Remaining Counter & Unsaved Leave Protection
           ------------------------------------------------------------------ */
        var $quizForm = $("#quizForm");
        if ($quizForm.length) {
            var isSubmittingQuiz = false;

            function syncRemainingText() {
                var $cards = getQuizCards();
                var total = $cards.length;
                var answered = 0;
                $cards.each(function () {
                    if ($(this).find('input[type="radio"]:checked').length > 0) answered += 1;
                });
                var rem = Math.max(0, total - answered);
                var $remEl = $("#quizRemainingText");
                if ($remEl.length) {
                    $remEl.text(rem === 0 ? "· All answered — ready to submit!" : "· " + rem + " remaining");
                }
            }

            syncRemainingText();
            $(document).on("change", '#quizForm input[type="radio"]', syncRemainingText);
            $("#clearQuizBtn").on("click", function () {
                setTimeout(syncRemainingText, 0);
            });

            $quizForm.on("submit", function () {
                if ($quizForm.find(".is-unanswered-error").length === 0) {
                    isSubmittingQuiz = true;
                }
            });

            if ($quizForm.attr("data-warn-unsaved") === "true") {
                window.addEventListener("beforeunload", function (e) {
                    if (isSubmittingQuiz) return;
                    if ($quizForm.find('input[type="radio"]:checked').length > 0) {
                        e.preventDefault();
                        e.returnValue = "";
                    }
                });
            }
        }

        /* ------------------------------------------------------------------
           Student Quiz Review: All / Incorrect / Correct Filter + Print
           ------------------------------------------------------------------ */
        $(document).on("click", ".js-review-filter", function () {
            var $btn = $(this);
            var mode = String($btn.attr("data-filter") || "all");
            $(".js-review-filter").removeClass("is-active").attr("aria-pressed", "false");
            $btn.addClass("is-active").attr("aria-pressed", "true");

            var shown = 0;
            $(".review-card[data-result]").each(function () {
                var res = String($(this).attr("data-result") || "");
                var match = (mode === "all" || res === mode);
                $(this).toggleClass("is-hidden", !match);
                if (match) shown += 1;
            });

            $("#reviewFilterEmpty").toggleClass("is-hidden", shown > 0);
        });

        $(document).on("click", ".js-print-review", function () {
            window.print();
        });
    });
}(jQuery));