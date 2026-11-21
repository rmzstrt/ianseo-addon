<?php
/**
 * ianselp — Affichage des scores en direct
 * Écran plein écran destiné à un vidéoprojecteur ou une TV.
 *
 * Les épreuves sont rendues à la suite dans un flux sur deux colonnes, qui
 * défile en continu et reboucle sans coupure. Chaque archer porte les flèches
 * de sa dernière volée (couleurs de la cible) et le score de cette volée ;
 * l'en-tête indique la distance et la volée en cours.
 *
 * Page autonome : elle n'inclut pas le template IANSEO (ni menu, ni CSS du
 * logiciel) et interroge data.php en boucle.
 *
 * Paramètres :
 *   ?tour=<ToId>  concours à afficher (sinon celui ouvert en session)
 *   ?demo=1       jeu de données factice, pour régler l'écran avant le concours
 */

require_once(dirname(dirname(__FILE__)) . '/config.php');
require_once('Common/Fun_Various.inc.php');
require_once(dirname(__FILE__) . '/Lib/Fun_ianselp.php');

$TourId = ianselp_TourId();
if (!$TourId) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><body style="font:16px sans-serif;padding:2em">'
       . 'Aucun concours sélectionné. Ouvrez un concours dans IANSEO, ou appelez cette page '
       . 'avec <code>?tour=&lt;numéro du concours&gt;</code>.</body>';
    exit;
}

$demo    = !empty($_REQUEST['demo']) ? 1 : 0;
$dataUrl = $CFG->ROOT_DIR . 'Modules/Custom/' . basename(dirname(__FILE__))
         . '/data.php?tour=' . $TourId . ($demo ? '&demo=1' : '');

// QR code de la page mobile, affiché en pied d'écran. Vide si l'adresse du
// serveur n'est pas joignable depuis un téléphone (voir la page de pilotage).
require_once(dirname(__FILE__) . '/Lib/Fun_ianselp_web.php');
$cfg       = ianselp_GetConfig($TourId);
$mobileUrl = $cfg['showqr'] ? ianselp_MobileUrl($TourId, $cfg) : '';
if ($mobileUrl !== '' && $demo) {
    $mobileUrl .= '&demo=1';
}
$qrSvg = $mobileUrl !== '' ? ianselp_QrSvg($mobileUrl) : '';
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Scores en direct</title>
<style>
/* Thème clair, pensé pour un vidéoprojecteur en plein jour : la lumière de la salle
   délave l'image, il n'y a plus de vrai noir. On garde donc du noir sur blanc pour les
   données, de grands aplats foncés à texte blanc pour la structure, des lignes toutes
   de la même couleur (seul le podium est coloré) et des flèches aux couleurs de la cible. */
:root {
    --bg:       #ffffff;
    --band:     #08224f;   /* en-tête et pied d'écran */
    --title:    #0f3d91;   /* titres d'épreuve */
    --line:     #5b6f94;
    --fg:       #000000;
    --muted:    #1f2937;
    --on-band:  #d6e4ff;
    --accent:   #ffd23f;   /* sur les aplats foncés */
    --prog-fg:  #9a3300;   /* archers en cours */
    --podium1:  #ffc400;
    --podium2:  #c4ccd8;
    --podium3:  #e8975a;
    --ok:       #5ee08a;
    --ko:       #ff8a8a;
}
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; }
body {
    background: var(--bg);
    color: var(--fg);
    font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    cursor: none;
}

header {
    display: flex;
    align-items: center;
    gap: 1.5vw;
    padding: 1.2vh 2vw;
    background: var(--band);
    flex: none;
}
.title { font-size: 2.4vh; color: var(--on-band); text-transform: uppercase; letter-spacing: .08em; white-space: nowrap; }
.event { flex: 1; font-size: 4.6vh; font-weight: 800; color: var(--accent); text-align: center; letter-spacing: .02em;
         overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.event em { font-style: normal; color: #fff; padding: 0 .6em; }
.event small { font-size: .55em; font-weight: 600; color: #fff; letter-spacing: .06em; text-transform: uppercase; margin-left: .8em; }
.meta  { display: flex; align-items: center; gap: 1vw; font-size: 2.4vh; color: #fff; white-space: nowrap; }
.dot   { width: 1.2vh; height: 1.2vh; border-radius: 50%; background: var(--ok); }
.dot.stale { background: var(--ko); }
.badge { font-size: 1.8vh; padding: .3vh .8vh; border-radius: .5vh; background: #b91c1c; color: #fff; letter-spacing: .05em; }

/* Fenêtre de défilement : le contenu déborde, on le translate. */
main { flex: 1; position: relative; overflow: hidden; padding: 0 2vw; min-height: 0; }
#scroller { position: absolute; left: 2vw; right: 2vw; top: 0; will-change: transform; }

/* Deux colonnes, sans colonne vide : une épreuve de plus de 6 archers s'étale sur les deux colonnes
   (titre sur toute la largeur), les petites épreuves se placent côte à côte. */
.band { display: grid; grid-template-columns: 1fr 1fr; column-gap: 2vw; align-items: start; margin-bottom: calc(var(--row-h) * .25); }
.band > h2 { grid-column: 1 / -1; }
.col { min-width: 0; }
.sec + .sec { margin-top: calc(var(--row-h) * .25); }
h2 {
    font-size: calc(var(--font-row) * 1.1);
    background: var(--title);
    color: #fff;
    font-weight: 700;
    padding: calc(var(--row-h) * .14) 1vw;
    margin-top: calc(var(--row-h) * .12);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
h2 small.eq { font-size: .62em; font-weight: 600; color: #ffe08a; letter-spacing: .04em; }

/* Une ligne par archer : rang, nom et club, flèches de la dernière volée, score de la volée, total. */
.row {
    display: grid; align-items: center;
    grid-template-columns: calc(var(--font-row) * 2.8) minmax(0, 1fr) calc(var(--na) * var(--chip) * 1.24) calc(var(--font-row) * 1.9) calc(var(--font-row) * 2.5);
    height: var(--row-h);
    padding: 0 .4vw;
    border-bottom: .3vh solid var(--line);
}
main.noarrows .row { grid-template-columns: calc(var(--font-row) * 2.8) minmax(0, 1fr) calc(var(--font-row) * 2.5); }
main.noarrows .last, main.noarrows .es { display: none; }

.rk { text-align: center; font-size: var(--font-row); font-weight: 700; white-space: nowrap; }
.row.p1 .rkn, .row.p2 .rkn, .row.p3 .rkn { display: inline-block; min-width: calc(var(--font-row) * 1.3); padding: 0 .6vh; border-radius: .8vh; }
.row.p1 .rkn { background: var(--podium1); }
.row.p2 .rkn { background: var(--podium2); }
.row.p3 .rkn { background: var(--podium3); }

.who { min-width: 0; }
.row.late .who { padding-right: calc(var(--font-row) * 1.3); }   /* la marge porte le « V3 » d'un archer en retard */
.nm  { display: block; font-size: calc(var(--font-row) * .95); font-weight: 700; line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sub { display: block; font-size: calc(var(--font-row) * .64); font-weight: 600; line-height: 1.15; color: var(--muted);
       white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.row.prog .sub .st { color: var(--prog-fg); font-weight: 800; }

.last { position: relative; display: flex; align-items: center; gap: calc(var(--chip) * .12); }
.last i { position: absolute; right: 100%; margin-right: .6vh; font-style: normal; font-size: calc(var(--font-row) * .5);
          font-weight: 800; color: var(--prog-fg); white-space: nowrap; }
.es { justify-self: center; min-width: calc(var(--font-row) * 1.7); text-align: center; font-size: calc(var(--font-row) * .82); font-weight: 800;
      color: var(--band); background: #dbe5f5; box-shadow: inset 0 0 0 .35vh var(--title); border-radius: .8vh; padding: .2vh .5vh;
      font-variant-numeric: tabular-nums; }
.es:empty { visibility: hidden; }
.sc { text-align: right; font-size: calc(var(--font-row) * 1.05); font-weight: 800; font-variant-numeric: tabular-nums; }

/* Les flèches, aux couleurs de la cible : 10-9 jaune, 8-7 rouge, 6-5 bleu, 4-3 noir, 2-1 blanc, manqué gris. */
.a { display: inline-flex; align-items: center; justify-content: center; width: var(--chip); height: var(--chip);
     border-radius: calc(var(--chip) * .24); font-size: calc(var(--chip) * .52); font-weight: 800; }
.a.g { background: #ffd800; color: #000; }
.a.r { background: #e3262b; color: #fff; }
.a.b { background: #1e90e6; color: #000; }
.a.k { background: #1b1b1b; color: #fff; }
.a.w { background: #fff; color: #000; box-shadow: inset 0 0 0 .3vh #1b1b1b; }
.a.m { background: #d1d5db; color: #374151; box-shadow: inset 0 0 0 .3vh #6b7280; }

footer {
    display: flex; align-items: center; justify-content: space-between; gap: 1.5vw;
    padding: 1vh 2vw; background: var(--band);
    font-size: 2vh; color: var(--on-band); flex: none;
}

/* En plein écran, le pied d'écran (compteurs, raccourcis, QR code) disparaît : plus de place pour les scores. */
body.fs footer { display: none; }

.empty { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
         font-size: 4vh; font-weight: 700; color: var(--muted); text-align: center; }

/* Plusieurs départs : une pastille de couleur par départ (D1 bleu, D2 orange, D3 vert, D4 violet). */
.dep { display: inline-block; margin-left: .6vh; padding: 0 .6vh; border-radius: .6vh; background: #0f3d91; color: #fff;
       font-size: calc(var(--font-row) * .5); font-weight: 600; vertical-align: middle; }
.dep.d2 { background: #9a3300; }
.dep.d3 { background: #0f5c25; }
.dep.d4 { background: #6b21a8; }

/* QR code de la page mobile (pied d'écran) et version plein écran (touche Q). */
footer .qr { display: flex; align-items: center; gap: 1.2vw; flex: none; }
footer .qr-text { text-align: right; line-height: 1.25; color: #fff; }
footer .qr-text b { display: block; font-size: 2.8vh; color: var(--accent); }
footer .qr svg { display: block; flex: none; width: 15vh; height: 15vh; border-radius: .8vh; }

#qrBig {
    position: fixed; inset: 0; z-index: 10;
    display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3vh;
    background: #fff; text-align: center; padding: 0 4vw;
}
#qrBig[hidden] { display: none; }
#qrBig h1 { font-size: 6vh; color: var(--title); }
#qrBig svg { display: block; width: min(60vh, 80vw); height: min(60vh, 80vw); border: .6vh solid var(--band); border-radius: 1.5vh; }
#qrBig p { font-size: 3vh; font-weight: 600; color: var(--fg); word-break: break-all; }
</style>
</head>
<body>

<header>
    <div class="title" id="title">&nbsp;</div>
    <div class="event" id="event">Chargement…</div>
    <div class="meta">
        <span class="badge" id="demoBadge" hidden>DÉMO</span>
        <span class="dot" id="dot"></span>
        <span id="clock">--:--</span>
    </div>
</header>

<main id="main"><div id="scroller"></div></main>

<footer>
    <span id="summary">&nbsp;</span>
    <span>Espace : pause &middot; &larr; &rarr; : épreuve &middot; F : plein écran<?php echo $qrSvg !== '' ? ' &middot; Q : QR code en grand' : ''; ?></span>
<?php if ($qrSvg !== '') { ?>
    <span class="qr">
        <span class="qr-text"><b>Suivez votre archer</b>Scannez avec votre téléphone</span>
        <?php echo $qrSvg; ?>
    </span>
<?php } ?>
</footer>

<?php if ($qrSvg !== '') { ?>
<div id="qrBig" hidden>
    <h1>Suivez votre archer en direct</h1>
    <?php echo $qrSvg; ?>
    <p>Scannez avec votre téléphone, ou tapez&nbsp;: <?php echo htmlspecialchars($mobileUrl, ENT_QUOTES, 'UTF-8'); ?></p>
</div>
<?php } ?>

<script>
(function () {
    'use strict';

    var DATA_URL = <?php echo json_encode($dataUrl); ?>;

    var cfg     = { scrollsec: 20, refresh: 10, rows: 12 };
    var paused  = false;
    var offset  = 0;      // décalage vertical courant, en pixels
    var loopH   = 0;      // hauteur d'une copie du contenu
    var lastOk  = 0;      // date de la dernière réponse valide
    var lastTs  = 0;      // horodatage de la dernière frame
    var anchors = [];     // position verticale de chaque titre d'épreuve
    var refreshTimer = null;
    var multi   = false;  // plusieurs départs : on affiche la pastille D1 / D2
    var status  = null;   // où en est le tir : distance et volée de l'en-tête
    var arrows  = { na: 3, any: false };   // flèches par volée, et y a-t-il des flèches à afficher

    var $main     = document.getElementById('main');
    var $scroller = document.getElementById('scroller');
    var $event    = document.getElementById('event');
    var $qrBig    = document.getElementById('qrBig');   // absent si aucun QR code

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    function esc(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function tickClock() {
        var d = new Date();
        document.getElementById('clock').textContent = pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    // La taille du texte est bornée par la hauteur de ligne voulue ET par la
    // largeur d'une colonne : sans la seconde borne, les noms et les scores
    // seraient tronqués. Une ligne compte environ 23 em : rang, nom, flèches,
    // score de la volée et total.
    function fitRows() {
        var h = Math.max(24, Math.floor($main.clientHeight / Math.max(cfg.rows, 1)));
        var colW = ($main.clientWidth * 0.96 - window.innerWidth * 0.02) / 2;
        var em = 2.8 + 12 + 2.5 + 1 + (arrows.any ? arrows.na * 1.35 + 1.9 : 0);
        var f = Math.max(12, Math.min(Math.floor(h * 0.52), Math.floor(colW / em)));
        $main.style.setProperty('--row-h', h + 'px');
        $main.style.setProperty('--font-row', f + 'px');
        $main.style.setProperty('--chip', Math.round(f * (arrows.na > 3 ? 0.95 : 1.1)) + 'px');
        $main.style.setProperty('--na', arrows.na);
        $main.classList.toggle('noarrows', !arrows.any);
    }

    function depBadge(session) {
        // Une couleur par départ, pour les distinguer de loin.
        var n = ((parseInt(session, 10) || 1) - 1) % 4 + 1;
        return (multi && session) ? '<small class="dep d' + n + '">D' + esc(session) + '</small>' : '';
    }

    // Couleur d'une flèche selon sa valeur, comme les anneaux de la cible.
    function arrowClass(n) {
        return n >= 9 ? 'g' : n >= 7 ? 'r' : n >= 5 ? 'b' : n >= 3 ? 'k' : n >= 1 ? 'w' : 'm';
    }

    // Flèches de la dernière volée et score de cette volée. Le numéro de volée
    // n'est répété que pour un archer en cours qui n'est pas à la volée de l'en-tête.
    function isLate(it) { return !!(it.la && status && it.lp && it.lg !== status.g); }

    function lastEndHtml(it) {
        if (!it.la) { return '<div class="last"></div><div class="es"></div>'; }
        var label = isLate(it) ? '<i>' + (status.nd > 1 && it.ld !== status.d ? it.ld + '·' : '') + 'V' + esc(it.le) + '</i>' : '';
        var chips = it.la.map(function (a) { return '<span class="a ' + arrowClass(a[1]) + '">' + esc(a[0]) + '</span>'; }).join('');
        return '<div class="last">' + label + chips + '</div><div class="es">' + esc(it.lv) + '</div>';
    }

    // Classement à la volée N (section.eq > 0) : les archers du départ précédent
    // y sont comptés après N volées, comme s'ils venaient de tirer en même temps
    // que ceux du départ en cours. Sous le nom : le club, et leur score final ou « En cours ».
    function rowHtml(section, it) {
        var eq = section.eq > 0;
        var r = parseInt(it.rank, 10);
        var prog = eq && it.end !== null && it.end !== undefined;
        var cls = 'row' + (r === 1 ? ' p1' : r === 2 ? ' p2' : r === 3 ? ' p3' : '') + (prog ? ' prog' : '') + (isLate(it) ? ' late' : '');
        var sub = esc(it.club);
        if (eq && it.final !== null && it.final !== undefined) { sub += ' · Score final ' + esc(it.final); }
        else if (prog) { sub += '<span class="st"> · En cours</span>'; }
        return '<div class="' + cls + '">'
             +   '<div class="rk"><span class="rkn">' + esc(it.rank) + '</span>' + depBadge(it.session) + '</div>'
             +   '<div class="who"><span class="nm">' + esc(it.athlete) + '</span><span class="sub">' + sub + '</span></div>'
             +   lastEndHtml(it)
             +   '<div class="sc">' + esc(it.score) + '</div>'
             + '</div>';
    }

    // Le titre d'une épreuve (avec, en classement à la volée N, la volée de comparaison).
    function titleHtml(section) {
        var note = '';
        if (section.eq > 0) {
            note = ' <small class="eq">· à la volée ' + esc(section.eqe || section.eq)
                 + (status && status.nd > 1 && section.eqd && section.eqd !== status.d ? ' · distance ' + esc(section.eqd) : '') + '</small>';
        }
        return '<h2>' + esc(section.descr) + note + '</h2>';
    }

    function rowsHtml(section, from, to) {
        return section.items.slice(from, to).map(function (it) { return rowHtml(section, it); }).join('');
    }

    // Une épreuve dans une seule colonne.
    function singleHtml(section) {
        return '<div class="sec">' + titleHtml(section) + rowsHtml(section, 0, section.items.length) + '</div>';
    }

    // Une épreuve sur les deux colonnes : le titre sur toute la largeur, la première moitié des
    // archers à gauche, le reste à droite.
    function splitHtml(section) {
        var half = Math.ceil(section.items.length / 2);
        return '<div class="band sec">' + titleHtml(section)
             + '<div class="col">' + rowsHtml(section, 0, half) + '</div>'
             + '<div class="col">' + rowsHtml(section, half, section.items.length) + '</div></div>';
    }

    // Les petites épreuves consécutives sont réparties sur deux colonnes, chacune dans la
    // colonne la plus courte. Une petite épreuve isolée, elle, s'étale sur les deux colonnes.
    function runHtml(run) {
        if (run.length === 1) { return splitHtml(run[0]); }
        var cols = [[], []], h = [0, 0];
        run.forEach(function (s) {
            var c = h[0] <= h[1] ? 0 : 1;
            cols[c].push(s);
            h[c] += 1 + s.items.length;
        });
        return '<div class="band">' + cols.map(function (c) {
            return '<div class="col">' + c.map(singleHtml).join('') + '</div>';
        }).join('') + '</div>';
    }

    var SPLIT_OVER = 6;   // au-delà de ce nombre d'archers, une épreuve passe sur deux colonnes

    function layoutHtml(sections) {
        var html = '', run = [];
        sections.forEach(function (s) {
            if (s.items.length > SPLIT_OVER) {
                if (run.length) { html += runHtml(run); run = []; }
                html += splitHtml(s);
            } else {
                run.push(s);
            }
        });
        return html + (run.length ? runHtml(run) : '');
    }

    // En-tête : la distance et la volée en cours (la volée la plus avancée parmi
    // les archers qui n'ont pas fini).
    function statusHtml() {
        if (!status) { return 'Scores en direct'; }
        return (multi && status.s ? 'Départ ' + esc(status.s) + '<em>·</em>' : '')
             + (status.nd > 1 ? 'Distance ' + esc(status.d) + '<em>·</em>' : '')
             + 'Volée ' + esc(status.e) + '/' + esc(status.n)
             + (status.done ? '<small>terminé</small>' : '');
    }

    function render(sections) {
        $event.innerHTML = statusHtml();

        if (!sections.length) {
            $scroller.innerHTML = '';
            $main.querySelector('.empty') ||
                $main.insertAdjacentHTML('beforeend',
                    '<div class="empty">En attente des premiers scores…</div>');
            $event.textContent = 'Scores en direct';
            document.getElementById('summary').textContent = '';
            loopH = 0;
            return;
        }
        var empty = $main.querySelector('.empty');
        if (empty) { empty.remove(); }

        // Nombre de flèches par volée (3 en salle, 6 en extérieur) : il fixe la largeur de la colonne des flèches.
        var na = 0;
        sections.forEach(function (s) {
            s.items.forEach(function (it) { if (it.la) { na = Math.max(na, it.la.length); } });
        });
        arrows = { na: na || 3, any: na > 0 };

        var body = layoutHtml(sections);

        // Le contenu est rendu deux fois : quand la première copie est sortie
        // par le haut, la seconde occupe déjà l'écran, et on ramène le décalage
        // d'une hauteur de copie. La boucle est invisible.
        $scroller.innerHTML = '<div class="copy">' + body + '</div>'
                            + '<div class="copy" aria-hidden="true">' + body + '</div>';

        fitRows();
        measure();

        var total = sections.reduce(function (n, s) { return n + s.items.length; }, 0);
        document.getElementById('summary').textContent =
            sections.length + ' épreuve' + (sections.length > 1 ? 's' : '') +
            ' · ' + total + ' archer' + (total > 1 ? 's' : '');
    }

    // Hauteur d'une copie + position de chaque épreuve, pour la boucle et pour
    // les sauts d'épreuve au clavier.
    function measure() {
        var copy = $scroller.querySelector('.copy');
        loopH = copy ? copy.offsetHeight : 0;

        anchors = [];
        var sections = copy ? copy.querySelectorAll('.sec') : [];
        for (var i = 0; i < sections.length; i++) {
            anchors.push({ top: sections[i].offsetTop });
        }
        anchors.sort(function (a, b) { return a.top - b.top; });
        if (offset > loopH && loopH > 0) { offset = offset % loopH; }
    }

    // Le défilement est piloté par un setInterval et non par
    // requestAnimationFrame : rAF est suspendu dès que la fenêtre passe à
    // l'arrière-plan ou est masquée, ce qui figerait l'écran d'un poste laissé
    // seul. L'avancement est calculé à partir du temps réellement écoulé, donc
    // la vitesse reste juste même si les tics sont ralentis.
    function frame() {
        var now = (window.performance && performance.now) ? performance.now() : Date.now();
        var dt  = lastTs ? (now - lastTs) / 1000 : 0;
        lastTs  = now;

        // Un tic retardé est plafonné à une seconde, pas ignoré. Les
        // navigateurs ralentissent les minuteries à 1 Hz quand l'onglet n'est
        // pas au premier plan : plafonner plus bas ferait trainer le
        // défilement, l'ignorer le figerait, et ne pas plafonner du tout
        // ferait sauter l'écran après une longue mise en veille.
        if (dt > 1) { dt = 1; }

        // Rien à faire si tout tient à l'écran : on n'anime pas pour rien.
        var scrollable = loopH > $main.clientHeight + 2;

        if (!paused && scrollable && dt > 0) {
            offset += ($main.clientHeight / cfg.scrollsec) * dt;
            while (offset >= loopH) { offset -= loopH; }
            $scroller.style.transform = 'translateY(' + (-offset) + 'px)';
        } else if (!scrollable && offset !== 0) {
            offset = 0;
            $scroller.style.transform = 'translateY(0)';
        }
    }

    function armRefresh() {
        if (refreshTimer) { clearInterval(refreshTimer); }
        refreshTimer = setInterval(load, cfg.refresh * 1000);
    }

    function load() {
        var sep = DATA_URL.indexOf('?') >= 0 ? '&' : '?';
        fetch(DATA_URL + sep + '_=' + Date.now(), { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json.error) { throw new Error(json.error); }

                var oldRefresh = cfg.refresh;
                cfg.scrollsec = json.scrollsec || cfg.scrollsec;
                cfg.refresh   = json.refresh   || cfg.refresh;
                cfg.rows      = json.rows      || cfg.rows;
                if (cfg.refresh !== oldRefresh) { armRefresh(); }

                document.getElementById('title').textContent = json.title || '';
                document.getElementById('demoBadge').hidden  = !json.demo;

                multi  = !!json.multi;
                status = json.status || null;
                render(json.sections || []);

                lastOk = Date.now();
                document.getElementById('dot').classList.remove('stale');
            })
            .catch(function () {
                document.getElementById('dot').classList.add('stale');
            });
    }

    // Saut à l'épreuve précédente / suivante.
    function jump(step) {
        if (!anchors.length || !loopH) { return; }
        var y = offset % loopH;
        var i = 0;
        while (i < anchors.length - 1 && anchors[i + 1].top <= y + 4) { i++; }
        i = (i + step + anchors.length) % anchors.length;
        offset = anchors[i].top;
        $scroller.style.transform = 'translateY(' + (-offset) + 'px)';
    }

    setInterval(function () {
        tickClock();
        if (lastOk && Date.now() - lastOk > cfg.refresh * 3000) {
            document.getElementById('dot').classList.add('stale');
        }
    }, 1000);

    document.addEventListener('keydown', function (e) {
        if (e.key === ' ' || e.key === 'Spacebar' || e.code === 'Space') {
            paused = !paused;
            e.preventDefault();
        } else if (e.key === 'ArrowRight') {
            jump(1);
        } else if (e.key === 'ArrowLeft') {
            jump(-1);
        } else if ($qrBig && (e.key === 'q' || e.key === 'Q')) {
            $qrBig.hidden = !$qrBig.hidden;
        } else if ($qrBig && e.key === 'Escape') {
            $qrBig.hidden = true;
        } else if (e.key === 'f' || e.key === 'F') {
            if (document.fullscreenElement) { document.exitFullscreen(); }
            else { document.documentElement.requestFullscreen(); }
        }
    });

    // Plein écran (touche F, ou F11 du navigateur) : on masque le pied d'écran et on redimensionne.
    function syncFull() {
        var full = !!document.fullscreenElement
                || (Math.abs(window.innerHeight - screen.height) <= 2 && Math.abs(window.innerWidth - screen.width) <= 2);
        document.body.classList.toggle('fs', full);
        fitRows();
        measure();
    }

    window.addEventListener('resize', syncFull);
    document.addEventListener('fullscreenchange', syncFull);

    tickClock();
    syncFull();
    load();
    armRefresh();
    setInterval(frame, 33);   // ~30 images/s, suffisant pour un défilement lent
})();
</script>
</body>
</html>
