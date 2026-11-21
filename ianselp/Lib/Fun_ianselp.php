<?php
/**
 * ianselp — Affichage des scores en direct
 * Fonctions communes.
 *
 * Ce fichier suppose que config.php a déjà été inclus par la page appelante.
 */

define('IANSELP_MODULE', 'ianselp');

/** Valeurs par défaut de la configuration (clés ModulesParameters : 20 car. max). */
function ianselp_Defaults()
{
    return array(
        'events'    => array(), // codes d'épreuve à afficher ; vide = toutes
        'scrollsec' => 20,      // secondes pour faire défiler une hauteur d'écran
        'refresh'   => 10,      // secondes entre deux interrogations du serveur
        'rows'      => 12,      // lignes visibles à l'écran (pilote la taille du texte)
        'dist'      => 0,       // 0 = total, sinon n° de distance
        'title'     => '',      // titre libre ; vide = nom du concours
        'baseurl'   => '',      // adresse donnée aux spectateurs ; vide = détectée
        'showqr'    => 1,       // 1 = QR code de la page mobile sur l'écran
    );
}

/**
 * Détermine le tournoi à afficher.
 * Accepte ?tour=<ToId> pour permettre un affichage sur un poste sans session
 * IANSEO (vidéoprojecteur), sinon reprend le tournoi ouvert en session.
 *
 * @return int 0 si aucun tournoi valide
 */
function ianselp_TourId()
{
    $TourId = 0;
    if (isset($_REQUEST['tour']) && ctype_digit((string)$_REQUEST['tour'])) {
        $TourId = (int)$_REQUEST['tour'];
    } elseif (!empty($_SESSION['TourId'])) {
        $TourId = (int)$_SESSION['TourId'];
    }
    if (!$TourId) {
        return 0;
    }

    $Rs = safe_r_sql("SELECT ToId FROM Tournament WHERE ToId=" . StrSafe_DB($TourId));
    return safe_num_rows($Rs) ? $TourId : 0;
}

/** Lit la configuration du module pour un tournoi, complétée par les défauts. */
function ianselp_GetConfig($TourId)
{
    $cfg = ianselp_Defaults();
    foreach ($cfg as $key => $default) {
        $cfg[$key] = getModuleParameter(IANSELP_MODULE, $key, $default, $TourId);
    }

    // Garde-fous : des valeurs aberrantes rendraient l'affichage inutilisable.
    $cfg['events']    = is_array($cfg['events']) ? $cfg['events'] : array();
    $cfg['scrollsec'] = max(5, min(120, (int)$cfg['scrollsec']));
    $cfg['refresh']   = max(3, min(300, (int)$cfg['refresh']));
    $cfg['rows']      = max(4, min(40,  (int)$cfg['rows']));
    $cfg['dist']      = max(0, min(8,   (int)$cfg['dist']));
    $cfg['title']     = (string)$cfg['title'];
    $cfg['baseurl']   = trim((string)$cfg['baseurl']);
    $cfg['showqr']    = empty($cfg['showqr']) ? 0 : 1;

    return $cfg;
}

/** Enregistre la configuration du module. */
function ianselp_SaveConfig($TourId, array $cfg)
{
    foreach (array_keys(ianselp_Defaults()) as $key) {
        if (array_key_exists($key, $cfg)) {
            setModuleParameter(IANSELP_MODULE, $key, $cfg[$key], $TourId);
        }
    }
}

/**
 * Liste des épreuves individuelles du tournoi, avec le nombre d'archers
 * effectivement classés dans chacune.
 */
function ianselp_EventList($TourId)
{
    $out = array();
    $Rs  = safe_r_sql(
        "SELECT e.EvCode,
                e.EvEventName,
                e.EvProgr,
                COUNT(i.IndId) AS Nb
           FROM Events AS e
           LEFT JOIN Individuals AS i ON i.IndEvent      = e.EvCode
                                     AND i.IndTournament = e.EvTournament
          WHERE e.EvTournament=" . StrSafe_DB($TourId) . "
            AND e.EvTeamEvent=0
          GROUP BY e.EvCode, e.EvEventName, e.EvProgr
          ORDER BY e.EvProgr, e.EvCode"
    );
    while ($row = safe_fetch($Rs)) {
        $out[$row->EvCode] = array(
            'code'  => $row->EvCode,
            'name'  => $row->EvEventName,
            'progr' => (int)$row->EvProgr,
            'nb'    => (int)$row->Nb,
        );
    }
    return $out;
}

/**
 * Classement de qualification en direct.
 *
 * S'appuie sur le moteur de classement officiel d'IANSEO (Obj_Rank_Abs), qui
 * lit la table Individuals. Celle-ci est recalculée par le cœur à chaque
 * enregistrement de feuille de marque (Qualification/UpdateQuals.php) ou de
 * flèche ISK (Qualification/UpdateArrow.php) : le classement est donc à jour
 * sans que ce module n'ait à recalculer quoi que ce soit.
 *
 * @return array sections normalisées prêtes à être encodées en JSON
 */
function ianselp_Ranking($TourId, array $events, $dist = 0)
{
    require_once('Common/Lib/Obj_RankFactory.php');

    $opts = array('tournament' => $TourId, 'dist' => (int)$dist);
    $opts['events'] = $events ? $events : '%';

    $rank = Obj_RankFactory::create('Abs', $opts);
    if (!$rank) {
        return array('lastUpdate' => 0, 'multi' => false, 'status' => null, 'sections' => array());
    }
    $rank->read();
    $data = $rank->getData();

    $sections = array();
    foreach ((isset($data['sections']) ? $data['sections'] : array()) as $section) {
        $items = array();
        foreach ($section['items'] as $item) {
            // Un archer sans aucune flèche tirée n'a pas sa place à l'écran.
            // On garde en revanche les IRM (DNS, DNF, DSQ...), où 'score' n'est
            // pas un nombre mais le code du forfait.
            if ((int)$item['hits'] <= 0 && is_numeric($item['score']) && (float)$item['score'] <= 0) {
                continue;
            }
            $items[] = array(
                // IANSEO laisse le rang à 0 tant que le classement n'a pas été
                // recalculé : mieux vaut ne rien afficher qu'un « 0 » faux.
                'rank'    => ((string)$item['rank'] === '0') ? '' : $item['rank'],
                'id'      => $item['id'],
                'session' => (int)$item['session'],
                'athlete' => $item['athlete'],
                'club'    => $item['countryName'],
                'target'  => $item['target'],
                'score'   => $item['score'],
                'gold'    => $item['gold'],
                'xnine'   => $item['xnine'],
                'hits'    => $item['hits'],
            );
        }
        if (!$items) {
            continue;
        }
        $sections[] = array(
            'event' => $section['meta']['event'],
            'descr' => $section['meta']['descr'],
            'items' => $items,
        );
    }

    // IANSEO initialise lastUpdate à 0000-00-00 : strtotime() renvoie alors une valeur négative.
    $lastUpdate = isset($data['meta']['lastUpdate']) ? @strtotime($data['meta']['lastUpdate']) : 0;
    if (!$lastUpdate || $lastUpdate < 0) { $lastUpdate = 0; }

    // Plusieurs départs : on sépare les archers terminés des archers en cours
    // (voir Fun_ianselp_departs.php). Sans objet pour le classement d'une seule distance.
    $multi  = false;
    $status = null;
    if ((int)$dist === 0 && $sections) {
        require_once(dirname(__FILE__) . '/Fun_ianselp_departs.php');
        $split    = ianselp_SplitStages($TourId, $sections);
        $sections = $split['sections'];
        $multi    = $split['multi'];
        $status   = $split['status'];
    }

    return array('lastUpdate' => (int)$lastUpdate, 'multi' => $multi, 'status' => $status, 'sections' => $sections);
}

/**
 * Jeu de données factice, pour régler l'écran / le vidéoprojecteur avant le
 * concours. N'interroge pas la base et n'y écrit rien.
 */
function ianselp_DemoRanking()
{
    $noms = array(
        'MARTIN Julien', 'BERNARD Camille', 'THOMAS Lucas', 'PETIT Emma',
        'ROBERT Hugo', 'RICHARD Léa', 'DURAND Nathan', 'DUBOIS Chloé',
        'MOREAU Enzo', 'LAURENT Manon', 'SIMON Théo', 'MICHEL Jade',
        'LEFEBVRE Noah', 'GARCIA Lina', 'DAVID Raphaël',
    );
    $clubs = array('ASPTT BASTIA', 'ARC CLUB AJACCIO', 'CIE DE CORTE', 'ARCHERS DU CAP');

    // Flèches d'une volée : paires [libellé, valeur], comme celles de Fun_ianselp_departs.php.
    $randArrows = function ($n) {
        $pool = array(array('10', 10), array('10', 10), array('X', 10), array('9', 9), array('9', 9), array('9', 9), array('8', 8),
                      array('8', 8), array('7', 7), array('6', 6), array('5', 5), array('4', 4), array('3', 3), array('1', 1), array('M', 0));
        $out = array();
        for ($i = 0; $i < $n; $i++) {
            $out[] = $pool[rand(0, count($pool) - 1)];
        }
        return $out;
    };

    $sections = array();
    // Des épreuves de tailles variées : plus de 6 archers (sur deux colonnes) et de petites (côte à côte).
    foreach (array('S1HCL' => array('Sénior 1 Homme Arc Classique', 11),
                   'S1FCL' => array('Sénior 1 Femme Arc Classique', 4),
                   'S3HCO' => array('Sénior 3 Homme Arc à Poulies', 3),
                   'S2HCL' => array('Sénior 2 Homme Arc Classique', 8),
                   'U18FCL' => array('U18 Femme Arc Classique', 2),
                   'U13HCL' => array('U13 Homme Arc Classique', 5)) as $code => $def) {
        list($descr, $count) = $def;
        $items = array();
        $score = 580;
        for ($i = 0; $i < $count; $i++) {
            $score -= rand(3, 14);
            $la = $randArrows(3);
            $items[] = array(
                'rank'    => $i + 1,
                'id'      => $code . '-' . $i,
                'session' => 1,
                'athlete' => $noms[($i + strlen($code)) % count($noms)],
                'club'    => $clubs[($i + strlen($descr)) % count($clubs)],
                'target'  => (1 + $i) . chr(65 + ($i % 4)),
                'score'   => $score,
                'gold'    => rand(10, 30),
                'xnine'   => rand(2, 15),
                'hits'    => 60,
                'la'      => $la,
                'lv'      => array_sum(array_column($la, 1)),
                'ld'      => 2,
                'le'      => 10,
                'lg'      => 20,
                'lp'      => 0,
            );
        }
        $sections[] = array('event' => $code, 'descr' => $descr, 'items' => $items);
    }

    // Première épreuve : le départ 2 en est à sa 3e volée, donc classement à la
    // volée 3 ; les archers du départ 1 y figurent avec leur score après 3 volées
    // et leur score final.
    $rows = array();
    foreach ($sections[0]['items'] as $i => $it) {
        $prog = ($i % 3 === 1);
        $la   = $randArrows(3);
        $rows[] = array(
            'rank'    => '',
            'id'      => $it['id'],
            'session' => $prog ? 2 : 1,
            'athlete' => $it['athlete'],
            'club'    => $it['club'],
            'target'  => $it['target'],
            'score'   => rand(78, 90),
            'gold'    => rand(2, 6),
            'xnine'   => rand(0, 3),
            'hits'    => $prog ? 9 : 60,
            'final'   => $prog ? null : (string)$it['score'],
            'end'     => $prog ? 3 : null,
            'la'      => $la,
            'lv'      => array_sum(array_column($la, 1)),
            'ld'      => 1,
            'le'      => 3,
            'lg'      => 3,
            'lp'      => $prog ? 1 : 0,
        );
    }
    usort($rows, function ($a, $b) { return $b['score'] - $a['score']; });
    foreach ($rows as $i => $r) {
        $rows[$i]['rank'] = (string)($i + 1);
    }
    $sections[0]['items']   = $rows;
    $sections[0]['eq']      = 3;
    $sections[0]['ends']    = 20;
    $sections[0]['eqTotal'] = count($rows);
    $sections[0]['eqBest']  = $rows[0]['score'];
    $sections[0]['eqe']     = 3;
    $sections[0]['eqd']     = 1;
    $sections[0]['eqn']     = 10;

    return array('lastUpdate' => time(), 'multi' => true,
                 'status' => array('g' => 3, 's' => 2, 'd' => 1, 'e' => 3, 'n' => 10, 'nd' => 2, 'done' => false),
                 'sections' => $sections);
}

/**
 * Nombre d'archers ayant tiré mais dont le rang n'est pas calculé.
 *
 * En fonctionnement normal, IANSEO recalcule le classement à chaque
 * enregistrement de feuille de marque. Un compteur non nul signale des scores
 * arrivés par un autre chemin (import, outil externe, simulation) : le
 * classement affiché serait alors incomplet.
 */
function ianselp_StaleCount($TourId)
{
    $Rs = safe_r_sql(
        "SELECT COUNT(*) AS Nb
           FROM Individuals AS i
           INNER JOIN Entries        AS e ON e.EnId = i.IndId AND e.EnTournament = i.IndTournament
           INNER JOIN Qualifications AS q ON q.QuId = e.EnId
          WHERE i.IndTournament=" . StrSafe_DB($TourId) . "
            AND e.EnAthlete=1
            AND e.EnIndFEvent=1
            AND q.QuHits > 0
            AND i.IndRank = 0"
    );
    $row = safe_fetch($Rs);
    return $row ? (int)$row->Nb : 0;
}

/**
 * Recalcule le classement de qualification, exactement comme le fait le cœur
 * après l'enregistrement d'une feuille de marque
 * (cf. Qualification/Fun_Qualification.local.inc.php).
 *
 * Écrit dans la table Individuals : réservé à la page de pilotage.
 */
function ianselp_Recalculate($TourId)
{
    require_once('Common/Lib/Obj_RankFactory.php');
    // Obj_Rank_Abs_calc::calculate() appelle SavedInPhase(), qui n'est pas
    // chargée par la factory.
    require_once('Common/Lib/Fun_Phases.inc.php');

    $Rs  = safe_r_sql("SELECT ToNumDist FROM Tournament WHERE ToId=" . StrSafe_DB($TourId));
    $row = safe_fetch($Rs);
    $numDist = $row ? (int)$row->ToNumDist : 0;

    $ok = true;
    for ($d = 0; $d <= $numDist; $d++) {
        $rank = Obj_RankFactory::create('Abs', array(
            'tournament' => $TourId,
            'events'     => '%',
            'dist'       => $d,
        ));
        if (!$rank || !$rank->calculate()) {
            $ok = false;
        }
    }
    return $ok;
}
