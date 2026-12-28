/**
 * FiMi (FitMind) — Client-Side Validation & Material 3 Expressive Interactions
 * Fully Compatible with jQuery 4.0.0+ (Zero External CDN Dependencies)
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

    // Native replacement for jQuery.trim() (removed in jQuery 4.0.0)
    function trimStr(val) {
        return String(val == null ? "" : val).trim();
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
        $field.addClass("is-invalid").attr("aria-invalid", "true");
    }

    function showAlert($box, $textEl, msg) {
        if ($textEl && $textEl.length) $textEl.text(msg);
        $box.removeClass("is-hidden").show();
    }

    function hideAlert($box) {
        $box.addClass("is-hidden").hide();
    }

    function prefersReducedMotion() {
        return window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    }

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

    function updateQuizProgressBar() {
        var $cards = $(".question-card, .quiz-question-card");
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
        $("#quizProgressBar").css("width", pct + "%");
        $("#quizProgressText").text(answered + " / " + total + " answered");
        $("#quizProgressPct").text(pct + "%");
        buildWavyPath(pct, wavePhase);
        if (!prefersReducedMotion() && pct > 0 && pct < 100 && !waveRaf) {
            waveRaf = window.requestAnimationFrame(animateWaveLoop);
        }
    }

    function openM3eModal(modalId) {
        var el = document.getElementById(modalId);
        if (!el) return;

        var $el = $(el);
        clearFieldErrors($el.find("form"));
        $el.find(".alert-danger").each(function () {
            if (!trimStr($(this).text())) {
                hideAlert($(this));
            }
        });

        if (typeof el.showModal === "function") {
            if (!el.open) {
                el.showModal();
            }
        } else {
            el.setAttribute("open", "open");
        }

        var $focusEl = $el.find("[data-autofocus], input:not([type='hidden']), textarea, select").first();
        if ($focusEl.length) {
            setTimeout(function () { $focusEl.trigger("focus"); }, 40);
        }
    }

    function closeM3eModal(modalId) {
        var el = document.getElementById(modalId);
        if (!el) return;
        if (typeof el.close === "function") {
            if (el.open) el.close();
        } else {
            el.removeAttribute("open");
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

        // Generic M3E form modal triggers & auto-open (edit mode / new=1 / server error)
        $(document).on("click", "[data-modal-open]", function (e) {
            e.preventDefault();
            var targetId = String($(this).data("modal-open") || "");
            if (targetId) openM3eModal(targetId);
        });

        $(document).on("click", "[data-modal-close]", function (e) {
            e.preventDefault();
            var targetId = String($(this).data("modal-close") || "");
            if (targetId) closeM3eModal(targetId);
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
            // Allow dismissing read-only modals (like Note Reader) by clicking the scrim backdrop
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

        // Student Note Reader Popup Modal (replaces broken inline slideDown)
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

            openM3eModal("noteReaderModal");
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
        $(document).on("keydown", function (e) { if (e.key === "Escape") closeMenus(); });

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

        $("#inquiryForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#inquiryErrorBox");
            var $txt = $("#inquiryErrorText");
            clearFieldErrors($form);
            hideAlert($err);
            var name = trimStr($("#sender_name").val());
            var email = trimStr($("#sender_email").val());
            var msg = trimStr($("#message").val());
            if (!name || !email || !msg) {
                if (!name) flagField($("#sender_name"));
                if (!email) flagField($("#sender_email"));
                if (!msg) flagField($("#message"));
                showAlert($err, $txt, "Please fill in your name, email address, and message before submitting.");
                e.preventDefault();
                return false;
            }
            if (!isValidEmail(email)) {
                flagField($("#sender_email"));
                showAlert($err, $txt, "Please enter a valid email address.");
                e.preventDefault();
                return false;
            }
            if (msg.length < 5) {
                flagField($("#message"));
                showAlert($err, $txt, "Please enter an inquiry message (at least 5 characters).");
                e.preventDefault();
                return false;
            }
            showLoader("Sending inquiry…");
            return true;
        });

        $("#loginForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#loginErrorBox");
            var $txt = $("#loginErrorText");
            clearFieldErrors($form);
            hideAlert($err);
            var email = trimStr($("#login_email").val());
            var pw = String($("#login_password").val() || "");
            if (!email || !pw) {
                if (!email) flagField($("#login_email"));
                if (!pw) flagField($("#login_password"));
                showAlert($err, $txt, "Please enter both your email address and password.");
                e.preventDefault();
                return false;
            }
            if (!isValidEmail(email)) {
                flagField($("#login_email"));
                showAlert($err, $txt, "Please enter a valid email address format.");
                e.preventDefault();
                return false;
            }
            showLoader("Signing you in…");
            return true;
        });

        $("#registerForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#registerErrorBox");
            var $txt = $("#registerErrorText");
            clearFieldErrors($form);
            hideAlert($err);
            var name = trimStr($("#full_name").val());
            var email = trimStr($("#email").val());
            var pw = String($("#password").val() || "");
            var cpw = String($("#confirm_password").val() || "");
            if (!name || !email || !pw || !cpw) {
                if (!name) flagField($("#full_name"));
                if (!email) flagField($("#email"));
                if (!pw) flagField($("#password"));
                if (!cpw) flagField($("#confirm_password"));
                showAlert($err, $txt, "All fields are required to create a student account.");
                e.preventDefault();
                return false;
            }
            if (name.length < 2) {
                flagField($("#full_name"));
                showAlert($err, $txt, "Please enter your full name (2 to 100 characters).");
                e.preventDefault();
                return false;
            }
            if (!isValidEmail(email)) {
                flagField($("#email"));
                showAlert($err, $txt, "Please enter a valid email address format.");
                e.preventDefault();
                return false;
            }
            if (pw.length < 8) {
                flagField($("#password"));
                showAlert($err, $txt, "Password must be at least 8 characters long.");
                e.preventDefault();
                return false;
            }
            if (pw !== cpw) {
                flagField($("#confirm_password"));
                showAlert($err, $txt, "Password and Confirm Password do not match.");
                e.preventDefault();
                return false;
            }
            showLoader("Creating student account…");
            return true;
        });

        if ($("#quizForm").length) {
            updateQuizProgressBar();
            $(document).on("change", '#quizForm input[type="radio"]', function () {
                var $card = $(this).closest(".question-card, .quiz-question-card");
                $card.find(".option-tile, .quiz-option").removeClass("is-selected");
                $(this).closest(".option-tile, .quiz-option").addClass("is-selected");
                updateQuizProgressBar();
                if ($("#quizForm .is-unanswered-error").length === 0) hideAlert($("#quizValidationAlert"));
            });
            $(document).on("click", ".quiz-jump-chip", function () {
                var key = String($(this).data("jump-target") || "");
                var target = document.getElementById(key) ||
                    document.querySelector('[data-question-number="' + key + '"], [data-qnum="' + key + '"]');
                if (target) target.scrollIntoView({ behavior: "smooth", block: "center" });
            });
            $("#clearQuizBtn").on("click", function () {
                $('#quizForm input[type="radio"]').prop("checked", false);
                $("#quizForm .option-tile, #quizForm .quiz-option").removeClass("is-selected");
                $("#quizForm .question-card, #quizForm .quiz-question-card").removeClass("is-answered is-unanswered-error");
                $(".quiz-jump-chip").removeClass("is-answered is-missing");
                hideAlert($("#quizValidationAlert"));
                updateQuizProgressBar();
                showSnackbar("Selections cleared");
            });
            $("#quizForm").on("submit", function (e) {
                var missing = [];
                $(".question-card, .quiz-question-card").each(function () {
                    var $card = $(this);
                    var $chip = getQuizCardChip($card);
                    if ($card.find('input[type="radio"]:checked').length === 0) {
                        $card.addClass("is-unanswered-error");
                        $chip.addClass("is-missing");
                        missing.push({ num: $card.data("qnum") || $card.data("question-number"), el: this });
                    }
                });
                if (missing.length > 0) {
                    e.preventDefault();
                    showAlert(
                        $("#quizValidationAlert"),
                        $("#quizValidationText"),
                        "Please answer every question before submitting. Unanswered: Question " +
                            missing.map(function (m) { return "#" + m.num; }).join(", ") + "."
                    );
                    missing[0].el.scrollIntoView({ behavior: "smooth", block: "center" });
                    return false;
                }
                showLoader("Grading your assessment…");
                return true;
            });
        }

        $("#noteForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#noteErrorBox");
            var $txt = $("#noteErrorText");
            clearFieldErrors($form);
            hideAlert($err);
            var sid = $("#note_subject").val();
            var title = trimStr($("#topic_title").val());
            var content = trimStr($("#note_content").val());
            if (!sid || !title || !content) {
                if (!sid) flagField($("#note_subject"));
                if (!title) flagField($("#topic_title"));
                if (!content) flagField($("#note_content"));
                showAlert($err, $txt, "Please select a subject and enter both a Topic Title and Revision Content.");
                e.preventDefault();
                return false;
            }
            showLoader("Saving revision note…");
            return true;
        });

        $(document).on("change", '#questionForm input[name="correct_option"]', function () {
            $("#questionForm .author-option-row").removeClass("is-correct-key");
            $(this).closest(".author-option-row").addClass("is-correct-key");
        });

        $("#questionForm").on("submit", function (e) {
            var $form = $(this);
            var $err = $("#questionErrorBox");
            var $txt = $("#questionErrorText");
            clearFieldErrors($form);
            hideAlert($err);
            var prompt = trimStr($("#question_text").val());
            var exp = trimStr($("#explanation").val());
            var opts = [$("#option_a"), $("#option_b"), $("#option_c"), $("#option_d")];
            var missing = false;
            if (!$("#q_subject").val()) { flagField($("#q_subject")); missing = true; }
            if (!prompt) { flagField($("#question_text")); missing = true; }
            opts.forEach(function ($o) { if (!trimStr($o.val())) { flagField($o); missing = true; } });
            if (!exp) { flagField($("#explanation")); missing = true; }
            if (missing) {
                showAlert($err, $txt, "Please complete the question text, all four options (A–D), and the explanatory rationale.");
                e.preventDefault();
                return false;
            }
            if (!$('#questionForm input[name="correct_option"]:checked').length) {
                showAlert($err, $txt, "Please select which option (A, B, C, or D) is the correct answer key.");
                e.preventDefault();
                return false;
            }
            showLoader("Saving question…");
            return true;
        });

        var pendingArchiveForm = null;
        var dialogEl = document.getElementById("fimiConfirmDialog");
        $(document).on("submit", ".confirm-archive-form", function (e) {
            var form = this;
            if (form.dataset.m3eConfirmed === "1") {
                showLoader("Archiving record…");
                return true;
            }
            var msg = $(form).data("confirm-msg") ||
                ("Archive \"" + ($(form).data("item-label") || "this record") + "\"? It will be hidden from active students.");
            if (dialogEl && typeof dialogEl.showModal === "function") {
                e.preventDefault();
                pendingArchiveForm = form;
                $("#fimiConfirmMessage").text(msg);
                dialogEl.showModal();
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
            if (dialogEl && dialogEl.open) dialogEl.close();
        });

        $("#fimiConfirmAccept").on("click", function () {
            if (!pendingArchiveForm) return;
            var form = pendingArchiveForm;
            pendingArchiveForm = null;
            form.dataset.m3eConfirmed = "1";
            if (dialogEl && dialogEl.open) dialogEl.close();
            form.submit();
        });
    });
}(jQuery));