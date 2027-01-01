<?php

/**
 * FiMi (FitMind) - Idempotent Database Seed Script
 * Generates PASSWORD_BCRYPT (cost 12) hashes and seeds Admin/Teacher/Student accounts,
 * Business & Commerce subjects, revision notes, 10 MCQ questions, sample quiz attempts,
 * and a sample inquiry.
 */

function fimi_run_seed(PDO $pdo): array
{
    $summary = [
        'users' => 0,
        'subjects' => 0,
        'notes' => 0,
        'questions' => 0,
        'attempts' => 0,
        'inquiries' => 0,
    ];

    $pdo->beginTransaction();

    try {
        $dev_password_hash = password_hash('Password123!', PASSWORD_BCRYPT, ['cost' => 12]);
        $seed_users = [
            ['Student Account', 'student@internationalsch.edu', 'Student'],
            ['Teacher Account', 'teacher@internationalsch.edu', 'Teacher'],
            ['System Administrator', 'admin@internationalsch.edu', 'Admin'],
            ['Ranjenii Subramaniam', 'ranjenii@internationalsch.edu', 'Teacher'],
            ['Lingeshevaran A/L Vejanthern', 'lingesh@internationalsch.edu', 'Student'],
            ['Izz Syaddad Razin', 'izz@internationalsch.edu', 'Admin'],
            ['Ilman Danial bin Erhan', 'ilman@internationalsch.edu', 'Admin'],
            ['Muhammad Fariz Zafran', 'fariz@internationalsch.edu', 'Teacher'],
            ['Muhammad Mukhriz', 'mukhriz@internationalsch.edu', 'Student'],
        ];

        $user_ids = [];
        $check_user = $pdo->prepare('SELECT user_id FROM user WHERE email = :email LIMIT 1');
        $ins_user = $pdo->prepare(
            'INSERT INTO user (full_name, email, password_hash, role, is_active)
             VALUES (:name, :email, :hash, :role, 1)'
        );

        foreach ($seed_users as [$name, $email, $role]) {
            $check_user->execute([':email' => $email]);
            $existing = $check_user->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $user_ids[$email] = (int) $existing['user_id'];
            } else {
                $ins_user->execute([
                    ':name' => $name,
                    ':email' => $email,
                    ':hash' => $dev_password_hash,
                    ':role' => $role,
                ]);
                $user_ids[$email] = (int) $pdo->lastInsertId();
                $summary['users']++;
            }
        }

        $seed_subjects = [
            [
                'Cambridge Business Studies',
                'Lower Secondary',
                'Covers enterprise, business factor inputs, market research methods, opportunity cost, and stakeholder decisions.',
            ],
            [
                'Cambridge Commerce',
                'Lower Secondary',
                'Covers production sectors, chain of distribution, retail and wholesale trade, and commercial support services.',
            ],
        ];

        $subject_ids = [];
        $check_subj = $pdo->prepare('SELECT subject_id FROM subject WHERE subject_name = :name LIMIT 1');
        $ins_subj = $pdo->prepare(
            'INSERT INTO subject (subject_name, curriculum_level, description, is_active)
             VALUES (:name, :level, :desc, 1)'
        );

        foreach ($seed_subjects as [$s_name, $s_level, $s_desc]) {
            $check_subj->execute([':name' => $s_name]);
            $existing = $check_subj->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $subject_ids[$s_name] = (int) $existing['subject_id'];
            } else {
                $ins_subj->execute([
                    ':name' => $s_name,
                    ':level' => $s_level,
                    ':desc' => $s_desc,
                ]);
                $subject_ids[$s_name] = (int) $pdo->lastInsertId();
                $summary['subjects']++;
            }
        }

        $teacher_id = $user_ids['ranjenii@internationalsch.edu'];
        $business_id = $subject_ids['Cambridge Business Studies'];
        $commerce_id = $subject_ids['Cambridge Commerce'];

        $seed_notes = [
            [
                $business_id,
                $teacher_id,
                'Topic 2.1: Market Research Methods',
                "Primary research entails collecting first-hand original data through questionnaires, interviews, observation, and focus groups.\n\nSecondary research uses existing published data such as governmental census population statistics, competitor trade journals, and historical sales archives. Secondary research is faster and lower cost, whereas primary research provides current, product-specific customer insights.",
            ],
            [
                $business_id,
                $teacher_id,
                'Topic 1.2: Enterprise & Opportunity Cost',
                "The four factors of production are Land, Labour, Capital, and Enterprise. Enterprise represents the entrepreneur combining land, labour, and capital to organize a business and take calculated risks.\n\nOpportunity cost measures the lost benefit of the next best alternative foregone whenever a business or consumer makes an economic choice.",
            ],
            [
                $commerce_id,
                $teacher_id,
                'Topic 1.4: Production & Trade Chain',
                "The chain of distribution links raw material extraction to primary, secondary, and tertiary stages.\n\n• Primary Sector: Extraction of natural resources (farming, mining, forestry).\n• Secondary Sector: Manufacturing and assembling raw inputs into finished goods.\n• Tertiary Sector: Commercial services including retailing, transport, banking, and insurance.",
            ],
            [
                $commerce_id,
                $teacher_id,
                'Topic 3.1: Aids to Trade & Wholesale Distribution',
                "Aids to trade facilitate smooth exchange between producers and final consumers. Key commercial services include banking (finance), insurance (risk transfer), transport (physical movement), warehousing (storage), and advertising (market communication).",
            ],
        ];

        $check_note = $pdo->prepare('SELECT note_id FROM revision_note WHERE topic_title = :title LIMIT 1');
        $ins_note = $pdo->prepare(
            'INSERT INTO revision_note (subject_id, user_id, topic_title, content, is_active)
             VALUES (:sid, :uid, :title, :content, 1)'
        );

        foreach ($seed_notes as [$sid, $uid, $title, $content]) {
            $check_note->execute([':title' => $title]);
            if (!$check_note->fetch()) {
                $ins_note->execute([
                    ':sid' => $sid,
                    ':uid' => $uid,
                    ':title' => $title,
                    ':content' => $content,
                ]);
                $summary['notes']++;
            }
        }

        $seed_questions = [
            [
                $business_id,
                'Which of the following is considered a primary method of market research?',
                'Analyzing competitor trade journals',
                'Distributing customer questionnaires directly to shoppers',
                'Reviewing governmental census population statistics',
                'Reading historical sales revenue archives',
                'B',
                'Questionnaires collect direct, primary first-hand data tailored to a business objective.',
            ],
            [
                $business_id,
                'What defines opportunity cost in business decision-making?',
                'The benefit foregone of the next best alternative',
                'The total financial capital required to initiate operations',
                'The fixed overhead cost of leasing factory premises',
                'The gross profit earned after deducting variable expenses',
                'A',
                'Opportunity cost measures the lost value of the next best alternative not chosen.',
            ],
            [
                $business_id,
                'Explain the role of enterprise in business factor inputs.',
                'Land and physical real estate',
                'Human labor and physical tasks',
                'Risk-taking and business organization',
                'Financial capital borrowed from bank',
                'C',
                'Enterprise represents the entrepreneur combining land, labor, and capital to organize a business and take risks.',
            ],
            [
                $business_id,
                'Why do businesses conduct secondary market research before launching a product?',
                'It uses existing published data that is quicker and cheaper to gather',
                'It guarantees 100% customer purchase commitment',
                'It replaces the need for all financial accounting records',
                'It eliminates competition within the domestic retail market',
                'A',
                'Secondary research relies on existing published sources, saving time and money during early planning.',
            ],
            [
                $business_id,
                'Which stakeholder group is primarily concerned with dividend returns and share value?',
                'Local community residents',
                'Shareholders and owners',
                'Raw material suppliers',
                'External tax auditors',
                'B',
                'Shareholders invest capital in expectation of dividends and long-term capital growth.',
            ],
            [
                $commerce_id,
                'Which activity belongs to the tertiary sector of commerce?',
                'Harvesting timber from managed forests',
                'Assembling smartphones in a factory',
                'Providing commercial banking and retail distribution services',
                'Extracting crude petroleum offshore',
                'C',
                'Tertiary sector activities provide commercial services such as banking, insurance, and retail distribution.',
            ],
            [
                $commerce_id,
                'What is the main commercial function of a wholesaler in the chain of distribution?',
                'Extracting raw minerals for factories',
                'Buying in bulk from producers and breaking bulk for retailers',
                'Regulating national central bank interest rates',
                'Manufacturing specialized industrial machinery',
                'B',
                'Wholesalers bridge manufacturers and small retailers by purchasing bulk quantities and breaking bulk.',
            ],
            [
                $commerce_id,
                'Which aid to trade protects businesses financially against fire, theft, or transit damage?',
                'Warehousing',
                'Advertising',
                'Insurance',
                'Telecommunications',
                'C',
                'Insurance transfers and pools financial risk so businesses can recover from unexpected losses.',
            ],
            [
                $commerce_id,
                'Why is warehousing essential in international and seasonal commerce?',
                'It increases product perishability before sale',
                'It balances supply and demand by storing goods until needed',
                'It eliminates the need for retail shops',
                'It converts secondary goods back into raw materials',
                'B',
                'Warehousing bridges the time gap between production and consumption, stabilizing supply.',
            ],
            [
                $commerce_id,
                'In the traditional chain of production, which stage comes immediately after primary extraction?',
                'Tertiary retailing',
                'Secondary manufacturing and processing',
                'Final household consumption',
                'Commercial export customs clearance',
                'B',
                'Secondary production processes raw materials from the primary sector into finished goods.',
            ],
        ];

        $check_q = $pdo->prepare('SELECT question_id FROM quiz_question WHERE question_text = :q LIMIT 1');
        $ins_q = $pdo->prepare(
            'INSERT INTO quiz_question
             (subject_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation, is_active)
             VALUES (:sid, :qt, :oa, :ob, :oc, :od, :co, :exp, 1)'
        );

        foreach ($seed_questions as [$sid, $qt, $oa, $ob, $oc, $od, $co, $exp]) {
            $check_q->execute([':q' => $qt]);
            if (!$check_q->fetch()) {
                $ins_q->execute([
                    ':sid' => $sid,
                    ':qt' => $qt,
                    ':oa' => $oa,
                    ':ob' => $ob,
                    ':oc' => $oc,
                    ':od' => $od,
                    ':co' => $co,
                    ':exp' => $exp,
                ]);
                $summary['questions']++;
            }
        }

        $attempt_count = (int) $pdo->query('SELECT COUNT(*) FROM quiz_attempt')->fetchColumn();
        if ($attempt_count === 0) {
            $lingesh_id = $user_ids['lingesh@internationalsch.edu'];
            $student_id = $user_ids['student@internationalsch.edu'];
            $mukhriz_id = $user_ids['mukhriz@internationalsch.edu'];

            $seed_attempts = [
                [$lingesh_id, $business_id, 5, 5, 100.00, '2026-10-24 10:15:00'],
                [$lingesh_id, $commerce_id, 5, 4, 80.00, '2026-10-22 14:30:00'],
                [$lingesh_id, $business_id, 5, 4, 80.00, '2026-10-18 09:05:00'],
                [$student_id, $commerce_id, 5, 2, 40.00, '2026-10-21 16:40:00'],
                [$mukhriz_id, $business_id, 5, 2, 40.00, '2026-10-20 11:20:00'],
            ];

            $ins_att = $pdo->prepare(
                'INSERT INTO quiz_attempt (user_id, subject_id, total_question, correct_count, score_percentage, attempt_date)
                 VALUES (:uid, :sid, :tq, :cc, :pct, :dt)'
            );

            foreach ($seed_attempts as [$uid, $sid, $tq, $cc, $pct, $dt]) {
                $ins_att->execute([
                    ':uid' => $uid,
                    ':sid' => $sid,
                    ':tq' => $tq,
                    ':cc' => $cc,
                    ':pct' => $pct,
                    ':dt' => $dt,
                ]);
                $summary['attempts']++;
            }
        }

        $inq_count = (int) $pdo->query('SELECT COUNT(*) FROM inquiry')->fetchColumn();
        if ($inq_count === 0) {
            $ins_inq = $pdo->prepare(
                'INSERT INTO inquiry (user_id, sender_name, sender_email, message)
                 VALUES (NULL, :name, :email, :msg)'
            );
            $ins_inq->execute([
                ':name' => 'Parent Inquiry',
                ':email' => 'parent@internationalsch.edu',
                ':msg' => 'Can students download their revision progress PDF for parent-teacher conferences?',
            ]);
            $summary['inquiries']++;
        }

        $pdo->commit();
        return $summary;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../config/database.php';

    if (!$pdo instanceof PDO) {
        fwrite(STDERR, "Database connection failed. Ensure fimi_db exists first.\n");
        exit(1);
    }

    try {
        $result = fimi_run_seed($pdo);
        echo "FiMi seed completed:\n";
        foreach ($result as $table => $inserted) {
            echo " - {$table}: {$inserted} new row(s) inserted\n";
        }
        echo "Seeded 9 accounts (3 Admin, 3 Teacher, 3 Student):\n";
        echo " - Admin:   admin@internationalsch.edu, izz@internationalsch.edu, ilman@internationalsch.edu\n";
        echo " - Teacher: teacher@internationalsch.edu, ranjenii@internationalsch.edu, fariz@internationalsch.edu\n";
        echo " - Student: student@internationalsch.edu, lingesh@internationalsch.edu, mukhriz@internationalsch.edu\n";
        echo "Default dev password for all seeded accounts: Password123!\n";
    } catch (Throwable $e) {
        fwrite(STDERR, 'Seed failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
