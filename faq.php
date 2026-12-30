<?php require_once "includes/header.php"; ?>

<?php
$faqs = $pdo->query("SELECT * FROM faqs WHERE ativo = 1 ORDER BY ordem ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<style>
.faq-hero{
    background:
        radial-gradient(circle at 15% 18%, rgba(46,125,50,.26), transparent 30%),
        radial-gradient(circle at 90% 12%, rgba(255,255,255,.12), transparent 30%),
        linear-gradient(135deg,#242A30,#11151B 65%,#071c2e);
    color:white;
    padding:92px 0 108px;
    position:relative;
    overflow:hidden;
}
.faq-hero::after{
    content:"";
    position:absolute;
    right:-250px;
    top:-280px;
    width:620px;
    height:620px;
    background:rgba(255,255,255,.07);
    border-radius:50%;
}
.faq-hero .container{position:relative;z-index:2;}
.faq-kicker{
    display:inline-flex;
    background:rgba(46,125,50,.16);
    border:1px solid rgba(46,125,50,.38);
    color:#81C784;
    padding:9px 14px;
    border-radius:999px;
    font-weight:900;
    text-transform:uppercase;
    letter-spacing:.8px;
    font-size:12px;
}
.faq-hero h1{
    font-size:clamp(42px,5vw,72px);
    margin:18px 0 14px;
    line-height:1.02;
}
.faq-hero p{
    max-width:780px;
    color:#dbeafe;
    font-size:20px;
    line-height:1.75;
    margin:0;
}
@media(max-width:700px){
    .faq-hero h1{font-size:clamp(26px,7vw,38px);letter-spacing:-1px;}
    .faq-hero p{font-size:15px;line-height:1.5;}
}
.faq-shell{margin-top:-52px;position:relative;z-index:5;}
.faq-list{
    max-width:880px;
    margin:0 auto;
    display:flex;
    flex-direction:column;
    gap:16px;
}
.faq-item{
    background:white;
    border:1px solid #e5e7eb;
    border-radius:24px;
    box-shadow:0 18px 50px rgba(0,0,0,.08);
    overflow:hidden;
}
.faq-question{
    width:100%;
    background:none;
    border:0;
    text-align:left;
    padding:22px 26px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:16px;
    cursor:pointer;
    font-weight:900;
    font-size:18px;
    color:#11151B;
}
.faq-toggle{
    flex-shrink:0;
    width:34px;
    height:34px;
    border-radius:50%;
    background:#eef2ff;
    color:#242A30;
    display:grid;
    place-items:center;
    font-size:20px;
    font-weight:900;
    transition:.25s ease;
}
.faq-item.open .faq-toggle{
    background:var(--cor-principal);
    color:white;
    transform:rotate(180deg);
}
.faq-answer{
    max-height:0;
    overflow:hidden;
    transition:max-height .3s ease;
}
.faq-answer-inner{
    padding:0 26px 24px;
    color:#475569;
    line-height:1.85;
    font-size:16px;
}
.faq-empty{
    max-width:880px;
    margin:0 auto;
    background:white;
    border-radius:24px;
    padding:30px;
    text-align:center;
    color:#64748b;
    font-weight:800;
}
</style>

<section class="faq-hero">
    <div class="container">
        <span class="faq-kicker"><?= te('faq.hero.kicker') ?></span>
        <h1><?= te('faq.hero.titulo') ?></h1>
        <p><?= te('faq.hero.texto') ?></p>
    </div>
</section>

<section class="section faq-shell">
    <div class="container">

        <?php if (!empty($faqs)): ?>
            <div class="faq-list">
                <?php foreach ($faqs as $f): ?>
                    <div class="faq-item" id="pergunta-<?= (int)$f['id'] ?>">
                        <button type="button" class="faq-question">
                            <span><?= htmlspecialchars($f['pergunta']) ?></span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner"><?= nl2br(htmlspecialchars($f['resposta'])) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="faq-empty"><?= te('faq.vazio.texto') ?></div>
        <?php endif; ?>

    </div>
</section>

<script>
document.querySelectorAll('.faq-question').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var item = btn.closest('.faq-item');
        var answer = item.querySelector('.faq-answer');
        var toggle = item.querySelector('.faq-toggle');
        var isOpen = item.classList.contains('open');

        if (isOpen) {
            item.classList.remove('open');
            answer.style.maxHeight = null;
            toggle.textContent = '+';
        } else {
            item.classList.add('open');
            answer.style.maxHeight = answer.scrollHeight + 'px';
            toggle.textContent = '−';
        }
    });
});
// 29/12/2026: a pesquisa do site traz à pergunta (#pergunta-12): abre-a logo
(function () {
    var alvo = /^#pergunta-\d+$/.test(location.hash) ? document.querySelector(location.hash) : null;
    if (alvo) { alvo.querySelector('.faq-question').click(); alvo.style.scrollMarginTop = '130px'; setTimeout(function () { alvo.scrollIntoView({ block: 'start' }); }, 60); }
})();
</script>

<?php require_once __DIR__ . '/includes/atualizacao.php'; /* data da última alteração (Selo, «Conteúdo» 1.3), 19/11/2026 */ ?>
<div class="container"><?= paginaAtualizada(['faqs' => ['atualizado_em', 'criado_em']], ['faq.']) ?></div>
<?php require_once "includes/footer.php"; ?>
