<?php
/** Passage des qualifications IANSEO à Duels : lecture seule, sans PDF. */
require_once(dirname(dirname(__FILE__)) . '/config.php');
require_once('Common/Fun_Various.inc.php');
require_once('Common/Lib/Obj_RankFactory.php');

CheckTourSession(true);
checkACL(AclOutput, AclReadOnly);
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$TourId = (int)($_SESSION['TourId'] ?? 0);
if ($TourId <= 0) {
    http_response_code(403);
    exit;
}
$Tour = safe_fetch(safe_r_sql(
    'SELECT ToName, ToGolds, ToXNine FROM Tournament WHERE ToId=' . StrSafe_DB($TourId)
));
if (!$Tour) {
    http_response_code(404);
    exit;
}
$entriesById = [];
$ages = ['U13','U15','U18','U21','S1','S2','S3'];
$entries = safe_r_sql('SELECT EnId, EnDivision, EnClass, EnSex FROM Entries WHERE EnTournament=' . StrSafe_DB($TourId) . ' AND EnAthlete=1');
while ($entry = safe_fetch($entries)) {
    $class = strtoupper(trim((string)$entry->EnClass));
    // French result profiles can use either H/F or M/W class suffixes.
    preg_match('/^(U13|U15|U18|U21|S1|S2|S3)([HFMW])?$/D', $class, $parts);
    $sex = $parts[2] ?? '';
    $sex = in_array($sex, ['H','M'], true) ? 'h' : (in_array($sex, ['F','W'], true) ? 'f' : '');
    if ($sex === '') {
        $sexCode = (string)($entry->EnSex ?? '');
        $sex = $sexCode === '0' ? 'h' : ($sexCode === '1' ? 'f' : '');
    }
    $entriesById[(string)$entry->EnId] = [
        'division'=>strtoupper(trim((string)$entry->EnDivision)),
        'age'=>$parts[1] ?? '',
        'sex'=>$sex,
    ];
}
$mapping = ['CO'=>'CO', 'CL'=>'CL', 'OPCL'=>'CL', 'BB'=>'BB', 'NU'=>'BB', 'OPBB'=>'BB', 'OPCO'=>'CO'];

$players = [];
$seen = [];
$hits = [];
$ignored = 0;
$error = '';
$number = static function ($value) {
    return is_scalar($value) && preg_match('/^\d+$/D', (string)$value) && (float)$value <= 100000;
};
try {
    // Official absolute ranking, total across distances. Do not use the live display:
    // it may rank scores mid-round when multiple sessions are shooting.
    $rank = Obj_RankFactory::create('Abs', ['tournament'=>$TourId, 'events'=>'%', 'dist'=>0]);
    if (!$rank) {
        throw new RuntimeException('Le classement officiel est indisponible.');
    }
    $rank->read();
    $data = $rank->getData();
    foreach (($data['sections'] ?? []) as $section) {
        foreach (($section['items'] ?? []) as $item) {
            $id = (string)($item['id'] ?? '');
            $entry = $entriesById[$id] ?? [];
            $weapon = $mapping[$entry['division'] ?? ''] ?? null;
            $name = trim((string)($item['athlete'] ?? ''));
            if (!$id || !$weapon || $name === '' || strlen($name) > 250 ||
                !$number($item['rank'] ?? null) || (int)$item['rank'] <= 0 ||
                !$number($item['score'] ?? null) || (int)($item['hits'] ?? 0) <= 0 ||
                !$number($item['gold'] ?? null) || !$number($item['xnine'] ?? null)) {
                $ignored++;
                continue;
            }
            $player = ['name'=>$name,'weapon'=>$weapon,'score'=>(int)$item['score'],
                       'ten'=>(int)$item['gold'],'nine'=>(int)$item['xnine'],
                       'age'=>$entry['age'],'sex'=>$entry['sex']];
            if (isset($seen[$id])) {
                if ($seen[$id] !== $player) {
                    throw new RuntimeException('Un archer figure avec des scores différents dans plusieurs épreuves.');
                }
                continue;
            }
            $seen[$id] = $player;
            $players[] = $player;
            $hits[(int)$item['hits']] = true;
        }
    }
    if (!$players) {
        $error = 'Aucun archer classé en poulies, classique ou barebow. Vérifiez le classement des qualifications.';
    } elseif (count($players) > 2000) {
        $error = 'Le classement dépasse la limite de 2 000 archers.';
    }
} catch (RuntimeException $e) {
    $error = $e->getMessage();
}
$payload = $error === '' ? json_encode([
    'format'=>'ianseo-duels-v1',
    'tournament'=>(string)$Tour->ToName,
    'ties'=>[(string)($Tour->ToGolds ?: '10'), (string)($Tour->ToXNine ?: '9')],
    'players'=>$players
], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) : false;

$PAGE_TITLE = 'Préparer les duels';
include('Common/Templates/head.php');
?>
<h1>Préparer les duels</h1>
<p>Concours : <strong><?= htmlspecialchars($Tour->ToName, ENT_QUOTES, 'UTF-8') ?></strong></p>
<p>Vérifiez que tous les départs ont terminé et que le classement des qualifications est à jour.
   Ne rassemblez que des scores comparables. L’add-on n’écrit aucun résultat dans IANSEO.</p>
<?php if (!$payload): ?>
<p role="alert"><?= htmlspecialchars($error ?: 'Classement illisible.', ENT_QUOTES, 'UTF-8') ?></p>
<?php else: ?>
<p><?= count($players) ?> archers classés. <?= $ignored ?> lignes écartées (non classées, forfaits ou armes non prises en charge).</p>
<?php if (count($hits) > 1): ?>
<p role="alert"><strong>À vérifier :</strong> le nombre de flèches enregistrées varie selon les archers. Certains départs peuvent ne pas être terminés.</p>
<?php endif; ?>
<style>
.duels-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.8rem;max-width:980px;margin:1.2rem 0}
.duels-filters fieldset{margin:0;padding:.6rem;min-width:0}
.duels-filters legend{font-weight:bold}
.duels-pick{display:inline-flex;align-items:center;padding:.34rem .5rem;margin:.13rem;border:1px solid #8da1b3;border-radius:.28rem;background:white;color:#0a2c46;cursor:pointer}
.duels-pick:has(input:checked){background:#dcecff;border-color:#1b5b95;font-weight:bold}
.duels-pick input{margin:0 .4rem 0 0}
.duels-select,.duels-select label{display:block;margin:.35rem 0}
.duels-ages button{margin:.35rem .25rem 0 .1rem}
#duels-selection{font-weight:bold}
</style>
<div id="duels-filters" class="duels-filters">
 <fieldset class="duels-ages"><legend>Catégories d’âge</legend>
  <?php foreach ($ages as $age): ?>
  <label class="duels-pick"><input type="checkbox" name="duels-age" value="<?= $age ?>" checked><?= $age ?></label>
  <?php endforeach; ?>
  <div><button type="button" id="duels-ages-all">Tout sélectionner</button><button type="button" id="duels-ages-none">Tout décocher</button></div>
 </fieldset>
 <fieldset><legend>Armes</legend>
  <label class="duels-pick"><input type="checkbox" name="duels-weapon" value="CO" checked>Poulies</label>
  <label class="duels-pick"><input type="checkbox" name="duels-weapon" value="BB" checked>Barebow</label>
  <label class="duels-pick"><input type="checkbox" name="duels-weapon" value="CL" checked>Classique</label>
  <label class="duels-select" for="duels-weapon-mode">Regroupement des armes</label>
  <select id="duels-weapon-mode">
   <option value="recurve">Classique + barebow ensemble ; poulies à part</option>
   <option value="split">Un tableau par arme</option>
   <option value="merged">Toutes les armes cochées ensemble</option>
  </select>
 </fieldset>
 <fieldset><legend>Hommes / Femmes</legend>
  <label class="duels-pick"><input type="radio" name="duels-sex" value="mixed" checked>Mixte</label>
  <label class="duels-pick"><input type="radio" name="duels-sex" value="h">Hommes</label>
  <label class="duels-pick"><input type="radio" name="duels-sex" value="f">Femmes</label>
  <label class="duels-pick"><input type="radio" name="duels-sex" value="separate">Hommes et femmes séparés</label>
 </fieldset>
</div>
<p id="duels-selection" role="status" aria-live="polite"></p>
<p id="duels-groups"></p>
<p id="duels-groups-warning"></p>
<p><label for="duels-url">Adresse de votre appli Duels</label><br>
   <input type="url" id="duels-url" size="52" placeholder="https://votre-site.chatgpt.site"
          aria-describedby="duels-url-hint" autocomplete="off" spellcheck="false"><br>
   <small id="duels-url-hint">Saisissez l’adresse de votre appli Duels. Elle reste dans ce navigateur.</small></p>
<p><button type="button" id="open-duels">Envoyer le classement vers Duels</button>
   <button type="button" id="save-duels">Télécharger le classement (.json)</button></p>
<p id="duels-status" role="status">Le classement sera proposé à l’import dans votre appli Duels ; les tableaux existants ne sont pas remplacés automatiquement.</p>
<script type="application/json" id="duels-payload"><?= $payload ?></script>
<script src="duels-filters.js?v=2" defer></script>
<script src="duels-bridge.js?v=2" defer></script>
<?php endif; ?>
<?php include('Common/Templates/tail.php'); ?>
