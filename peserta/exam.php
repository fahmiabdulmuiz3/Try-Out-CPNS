<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/logo.php';
$user = require_role('peserta');
$pdo = getDB();
$uid = (int)$user['id'];

$sessionId = (int)($_GET['session_id'] ?? 0);
$stmt = $pdo->prepare('
    SELECT s.*, p.title AS package_title, p.duration_minutes
    FROM exam_sessions s
    JOIN tryout_packages p ON p.id = s.package_id
    WHERE s.id = ? AND s.user_id = ? LIMIT 1
');
$stmt->execute([$sessionId, $uid]);
$session = $stmt->fetch();

if (!$session) {
    set_flash('danger', 'Sesi ujian tidak ditemukan atau bukan milik Anda.');
    redirect(base_url('peserta/packages.php'));
}

// Jika sudah selesai atau waktu habis, langsung finalisasi dan arahkan ke hasil
if ($session['status'] !== 'in_progress' || time() >= strtotime($session['expires_at'])) {
    $res = finalize_exam_session($pdo, $sessionId, true);
    redirect(base_url('peserta/result.php?id=' . (int)$res['id']));
}

$questionIds = json_decode($session['question_order_json'], true) ?: [];
if (empty($questionIds)) {
    set_flash('danger', 'Daftar soal sesi ujian kosong.');
    redirect(base_url('peserta/packages.php'));
}

// Ambil seluruh soal & opsi TANPA is_correct maupun score_weight (Keamanan Ujian!)
$inIds = implode(',', array_map('intval', $questionIds));
$qRows = $pdo->query("
    SELECT q.id, q.question_text, q.image_path, c.code AS cat_code, sc.name AS subcat_name
    FROM questions q
    JOIN categories c ON c.id = q.category_id
    LEFT JOIN subcategories sc ON sc.id = q.subcategory_id
    WHERE q.id IN ($inIds)
")->fetchAll(PDO::FETCH_UNIQUE);

$optRows = $pdo->query("
    SELECT id, question_id, option_label, option_text
    FROM question_options
    WHERE question_id IN ($inIds)
    ORDER BY option_label ASC
")->fetchAll();

$optionsByQ = [];
foreach ($optRows as $o) {
    $optionsByQ[(int)$o['question_id']][] = [
        'id' => (int)$o['id'],
        'label' => $o['option_label'],
        'text' => $o['option_text'],
    ];
}

// Ambil jawaban tersimpan
$ansRows = $pdo->prepare('SELECT question_id, selected_option_id, selected_label, is_doubtful FROM participant_answers WHERE session_id = ?');
$ansRows->execute([$sessionId]);
$savedMap = [];
foreach ($ansRows->fetchAll() as $a) {
    $savedMap[(int)$a['question_id']] = [
        'option_id' => $a['selected_option_id'] ? (int)$a['selected_option_id'] : null,
        'label' => $a['selected_label'],
        'doubtful' => (int)$a['is_doubtful'] === 1,
    ];
}

$examItems = [];
foreach ($questionIds as $idx => $qid) {
    $q = $qRows[$qid] ?? null;
    if (!$q) continue;
    $saved = $savedMap[$qid] ?? ['option_id' => null, 'label' => null, 'doubtful' => false];
    $examItems[] = [
        'index' => $idx,
        'id' => (int)$qid,
        'cat' => $q['cat_code'],
        'subcat' => $q['subcat_name'] ?: $q['cat_code'],
        'text' => $q['question_text'],
        'image' => $q['image_path'] ? asset_url($q['image_path']) : null,
        'options' => $optionsByQ[$qid] ?? [],
        'selected_option_id' => $saved['option_id'],
        'selected_label' => $saved['label'],
        'is_doubtful' => $saved['doubtful'],
    ];
}

$remainingSeconds = max(0, strtotime($session['expires_at']) - time());
$initialIndex = min(max(0, (int)$session['current_question_index']), max(0, count($examItems) - 1));

$pageTitle = 'Simulasi CAT — ' . $session['package_title'];
require_once __DIR__ . '/../includes/head_assets.php';
?>
<!-- Header CAT -->
<header class="cat-header sticky-top">
    <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-3">
            <?= render_brand_logo(34, true) ?>
            <div>
                <div class="fw-bold small lh-sm"><?= e($session['package_title']) ?></div>
                <small class="text-info opacity-75">Peserta: <?= e($user['full_name']) ?></small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="badge bg-success bg-opacity-25 text-white border border-success border-opacity-50 d-none d-md-inline-flex align-items-center gap-1" id="saveStatusBadge">
                <i class="bi bi-cloud-check"></i> Tersimpan
            </span>
            <div class="cat-timer-box d-flex align-items-center gap-2" id="catTimerBox">
                <i class="bi bi-stopwatch"></i>
                <span id="catCountdown">--:--:--</span>
            </div>
            <button type="button" class="btn btn-danger btn-sm fw-semibold px-3" id="btnFinishTop">
                <i class="bi bi-check2-square me-1"></i>Selesai Ujian
            </button>
        </div>
    </div>
</header>

<div class="container-fluid py-4 px-lg-4">
    <div class="row g-4">
        <!-- Area Soal Utama -->
        <div class="col-lg-8 col-xl-9">
            <div class="card-modern p-4 p-md-5 min-vh-50">
                <div class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-4 border-bottom gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-navy px-3 py-2 fs-6" id="qNumberBadge">Soal No. 1</span>
                        <span class="badge badge-soft-primary px-3 py-2" id="qCatBadge">TWK</span>
                    </div>
                    <small class="text-muted" id="qProgressText">Soal 1 dari <?= count($examItems) ?></small>
                </div>

                <div id="qTextContainer" class="fs-6 fw-medium mb-4" style="line-height: 1.75;"></div>
                <div id="qImageContainer" class="mb-4 d-none">
                    <img id="qImageEl" src="" alt="Gambar Soal" class="img-fluid rounded-3 border shadow-sm" style="max-height: 360px;">
                </div>

                <div id="qOptionsContainer" class="d-grid gap-2 mb-4"></div>

                <!-- Tombol Aksi Soal -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-3 border-top">
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light border px-3" id="btnPrev">
                            <i class="bi bi-arrow-left me-1"></i> Sebelumnya
                        </button>
                        <button type="button" class="btn btn-primary px-3" id="btnNext">
                            Selanjutnya <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-warning text-dark fw-medium" id="btnDoubt">
                            <i class="bi bi-flag me-1"></i> Tandai Ragu-Ragu
                        </button>
                        <button type="button" class="btn btn-outline-secondary" id="btnClearAnswer">
                            <i class="bi bi-eraser me-1"></i> Hapus Jawaban
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Panel Navigasi Nomor Soal -->
        <div class="col-lg-4 col-xl-3">
            <div class="card-modern p-3 sticky-top" style="top: 84px;">
                <h6 class="fw-bold text-navy mb-2">Navigasi Nomor Soal</h6>
                <div class="d-flex flex-wrap gap-2 small mb-3 pb-2 border-bottom">
                    <span><span class="badge bg-success">&nbsp;</span> Dijawab (<strong id="countAnswered">0</strong>)</span>
                    <span><span class="badge bg-warning text-dark">&nbsp;</span> Ragu (<strong id="countDoubt">0</strong>)</span>
                    <span><span class="badge bg-light border text-dark">&nbsp;</span> Kosong (<strong id="countEmpty">0</strong>)</span>
                </div>
                <div class="cat-nav-grid mb-3" id="catNavGrid" style="max-height: 380px; overflow-y: auto; padding: 2px;"></div>
                <button type="button" class="btn btn-danger w-100 fw-semibold py-2" id="btnFinishSide">
                    <i class="bi bi-send-check me-1"></i> Akhiri &amp; Kumpulkan Ujian
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const EXAM_CONFIG = {
    sessionId: <?= (int)$sessionId ?>,
    csrfToken: <?= json_encode(csrf_token()) ?>,
    saveUrl: <?= json_encode(base_url('api/exam_save.php')) ?>,
    finishUrl: <?= json_encode(base_url('api/exam_finish.php')) ?>,
    remainingSeconds: <?= (int)$remainingSeconds ?>,
    currentIndex: <?= (int)$initialIndex ?>,
    questions: <?= json_encode($examItems, JSON_UNESCAPED_UNICODE) ?>
};

let currentIndex = EXAM_CONFIG.currentIndex;
let remainingSeconds = EXAM_CONFIG.remainingSeconds;
let isSubmitting = false;

const elTimer = document.getElementById('catCountdown');
const elTimerBox = document.getElementById('catTimerBox');
const elSaveBadge = document.getElementById('saveStatusBadge');

function formatClock(sec) {
    sec = Math.max(0, sec);
    const h = String(Math.floor(sec / 3600)).padStart(2, '0');
    const m = String(Math.floor((sec % 3600) / 60)).padStart(2, '0');
    const s = String(sec % 60).padStart(2, '0');
    return `${h}:${m}:${s}`;
}

function tickTimer() {
    elTimer.textContent = formatClock(remainingSeconds);
    if (remainingSeconds <= 300) {
        elTimerBox.classList.add('timer-danger');
    }
    if (remainingSeconds <= 0 && !isSubmitting) {
        autoFinishOnTimeout();
        return;
    }
    remainingSeconds--;
}
tickTimer();
const timerInterval = setInterval(tickTimer, 1000);

function updateStats() {
    let ans = 0, dbt = 0, emp = 0;
    EXAM_CONFIG.questions.forEach(q => {
        if (q.is_doubtful) dbt++;
        else if (q.selected_option_id) ans++;
        else emp++;
    });
    document.getElementById('countAnswered').textContent = ans;
    document.getElementById('countDoubt').textContent = dbt;
    document.getElementById('countEmpty').textContent = emp;
}

function renderNavGrid() {
    const grid = document.getElementById('catNavGrid');
    grid.innerHTML = '';
    EXAM_CONFIG.questions.forEach((q, idx) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'cat-nav-btn';
        if (q.is_doubtful) btn.classList.add('doubtful');
        else if (q.selected_option_id) btn.classList.add('answered');
        if (idx === currentIndex) btn.classList.add('current');
        btn.textContent = idx + 1;
        btn.addEventListener('click', () => goToQuestion(idx));
        grid.appendChild(btn);
    });
    updateStats();
}

function renderQuestion() {
    const q = EXAM_CONFIG.questions[currentIndex];
    if (!q) return;

    document.getElementById('qNumberBadge').textContent = `Soal No. ${currentIndex + 1}`;
    document.getElementById('qCatBadge').textContent = `${q.cat} • ${q.subcat}`;
    document.getElementById('qProgressText').textContent = `Soal ${currentIndex + 1} dari ${EXAM_CONFIG.questions.length}`;
    document.getElementById('qTextContainer').innerHTML = q.text.replace(/\n/g, '<br>');

    const imgWrap = document.getElementById('qImageContainer');
    const imgEl = document.getElementById('qImageEl');
    if (q.image) {
        imgEl.src = q.image;
        imgWrap.classList.remove('d-none');
    } else {
        imgWrap.classList.add('d-none');
    }

    const optContainer = document.getElementById('qOptionsContainer');
    optContainer.innerHTML = '';
    q.options.forEach(opt => {
        const card = document.createElement('div');
        card.className = 'cat-option-card' + (q.selected_option_id === opt.id ? ' selected' : '');
        card.innerHTML = `<div class="cat-option-badge">${opt.label}</div><div class="pt-1 small">${opt.text}</div>`;
        card.addEventListener('click', () => selectOption(opt.id, opt.label));
        optContainer.appendChild(card);
    });

    document.getElementById('btnPrev').disabled = currentIndex === 0;
    document.getElementById('btnNext').disabled = currentIndex === EXAM_CONFIG.questions.length - 1;

    const btnDoubt = document.getElementById('btnDoubt');
    btnDoubt.classList.toggle('btn-warning', q.is_doubtful);
    btnDoubt.classList.toggle('btn-outline-warning', !q.is_doubtful);

    renderNavGrid();
}

async function saveCurrentState(q) {
    elSaveBadge.innerHTML = '<i class="bi bi-arrow-repeat"></i> Menyimpan...';
    try {
        const resp = await fetch(EXAM_CONFIG.saveUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': EXAM_CONFIG.csrfToken,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                session_id: EXAM_CONFIG.sessionId,
                question_id: q.id,
                option_id: q.selected_option_id,
                is_doubtful: q.is_doubtful ? 1 : 0,
                current_index: currentIndex
            })
        });
        const data = await resp.json();
        if (data.expired || data.finished) {
            clearInterval(timerInterval);
            window.location.href = `<?= e(base_url('peserta/result.php?id=')) ?>` + data.result_id;
            return;
        }
        if (typeof data.remaining_seconds === 'number') {
            remainingSeconds = data.remaining_seconds;
        }
        elSaveBadge.innerHTML = '<i class="bi bi-cloud-check"></i> Tersimpan';
    } catch (e) {
        elSaveBadge.innerHTML = '<i class="bi bi-wifi-off"></i> Offline (mencoba ulang)';
    }
}

function selectOption(optId, label) {
    const q = EXAM_CONFIG.questions[currentIndex];
    q.selected_option_id = optId;
    q.selected_label = label;
    renderQuestion();
    saveCurrentState(q);
}

function goToQuestion(idx) {
    if (idx < 0 || idx >= EXAM_CONFIG.questions.length) return;
    currentIndex = idx;
    renderQuestion();
}

document.getElementById('btnPrev').addEventListener('click', () => goToQuestion(currentIndex - 1));
document.getElementById('btnNext').addEventListener('click', () => goToQuestion(currentIndex + 1));

document.getElementById('btnDoubt').addEventListener('click', () => {
    const q = EXAM_CONFIG.questions[currentIndex];
    q.is_doubtful = !q.is_doubtful;
    renderQuestion();
    saveCurrentState(q);
});

document.getElementById('btnClearAnswer').addEventListener('click', () => {
    const q = EXAM_CONFIG.questions[currentIndex];
    q.selected_option_id = null;
    q.selected_label = null;
    renderQuestion();
    saveCurrentState(q);
});

async function submitExam() {
    if (isSubmitting) return;
    isSubmitting = true;
    clearInterval(timerInterval);
    try {
        const resp = await fetch(EXAM_CONFIG.finishUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': EXAM_CONFIG.csrfToken,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ session_id: EXAM_CONFIG.sessionId })
        });
        const data = await resp.json();
        if (data.redirect_url) {
            window.location.href = data.redirect_url;
        }
    } catch (e) {
        isSubmitting = false;
        Swal.fire('Gagal Menghubungi Server', 'Periksa koneksi Anda lalu klik Selesai Ujian lagi.', 'error');
    }
}

function confirmFinish() {
    const unanswered = EXAM_CONFIG.questions.filter(q => !q.selected_option_id).length;
    const doubtful = EXAM_CONFIG.questions.filter(q => q.is_doubtful).length;
    Swal.fire({
        title: 'Akhiri Ujian Sekarang?',
        html: `Masih terdapat <b>${unanswered}</b> soal belum dijawab dan <b>${doubtful}</b> soal ditandai ragu-ragu.<br>Setelah diakhiri, jawaban tidak dapat diubah lagi.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#DC2626',
        cancelButtonColor: '#64748B',
        confirmButtonText: 'Ya, Selesai & Nilai',
        cancelButtonText: 'Kembali Mengerjakan'
    }).then(res => {
        if (res.isConfirmed) {
            submitExam();
        }
    });
}

function autoFinishOnTimeout() {
    Swal.fire({
        title: 'Waktu Ujian Habis!',
        text: 'Sistem sedang menghitung nilai dan menyimpan hasil ujian Anda...',
        icon: 'info',
        allowOutsideClick: false,
        showConfirmButton: false
    });
    submitExam();
}

document.getElementById('btnFinishTop').addEventListener('click', confirmFinish);
document.getElementById('btnFinishSide').addEventListener('click', confirmFinish);

renderQuestion();
</script>
</body>
</html>
