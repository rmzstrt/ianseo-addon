# ianselp — Affichage des scores en direct

Module d'extension IANSEO qui projette le classement de qualification sur un
écran ou un vidéoprojecteur, mis à jour au fil de la saisie.

## Installation

Copier le contenu de ce dépôt dans un sous-dossier de `Modules/Custom/` de
l'installation IANSEO :

    <racine ianseo>/Modules/Custom/ianselp/

Le nom du dossier est libre : le module le déduit à l'exécution
(`basename(dirname(__FILE__))`). Aucune table à créer, aucun fichier du cœur à
modifier. L'entrée apparaît ensuite dans le menu **Sorties → Scores en direct**.

Testé sur IANSEO 2026-03-01 (rev 319), PHP 8.2, MariaDB.

## Fichiers

| Fichier | Rôle |
|---|---|
| `menu.php` | Entrée « Scores en direct » dans le menu **Sorties** |
| `index.php` | Page de pilotage : réglages + lancement de l'affichage |
| `live.php` | Écran plein écran (aucun template IANSEO, aucun menu) |
| `data.php` | Source JSON interrogée en boucle par `live.php` et `mobile.php` (cache de 4 s) |
| `mobile.php` | Page mobile des spectateurs : recherche d'un archer, suivi de son score |
| `Lib/Fun_ianselp.php` | Configuration, liste des épreuves, lecture du classement |
| `Lib/Fun_ianselp_web.php` | Adresse publique, QR code (SVG), cache de `data.php` |
| `Lib/Fun_ianselp_departs.php` | Plusieurs départs : classement à volée équivalente |

## Fonctionnement

L'écran a **deux colonnes**, sans jamais en laisser une vide : une épreuve de
**plus de 6 archers** s'étale sur les deux colonnes (titre sur toute la largeur,
première moitié des archers à gauche, le reste à droite) ; les **petites
épreuves** se placent côte à côte, chacune dans la colonne la plus courte, et une
petite épreuve isolée s'étale elle aussi sur les deux colonnes. Le tout forme un
**flux continu** qui défile vers le haut et reboucle sans coupure : le contenu est
rendu deux fois, et quand la première copie sort par le haut, on retranche
exactement sa hauteur au décalage — la seconde occupe alors la même position au
pixel près. Le seuil est la constante `SPLIT_OVER` de `live.php`.

Chaque ligne donne : le rang, le nom et le club, **les flèches de la dernière
volée** en pastilles aux couleurs de la cible (10-9 jaune, 8-7 rouge, 6-5 bleu,
4-3 noir, 2-1 blanc, manqué gris), **le score de cette volée** (encadré) et le
total. Les flèches sont lues dans les arrowstrings (`QuD<n>Arrowstring`) ; un
archer dont seuls les totaux ont été saisis n'a pas de pastilles. L'**en-tête**
indique le départ (s'il y en a plusieurs), la distance et la volée en cours
(« Départ 2 · Distance 1 · Volée 3/10 »), prises à l'archer le plus avancé parmi
ceux qui n'ont pas fini. Un archer en cours qui
n'est pas à cette volée porte son propre numéro (« V3 ») à gauche de ses flèches.
Il n'y a pas de ligne de titres de colonnes et les colonnes « 10 » et « 9 » ne
sont plus affichées.

Le défilement est piloté par `setInterval` et non par `requestAnimationFrame` :
rAF est suspendu dès que la fenêtre passe à l'arrière-plan, ce qui figerait un
écran laissé seul. L'avancement se calcule sur le temps réellement écoulé, avec
un tic plafonné à une seconde — les navigateurs ralentissent les minuteries à
1 Hz en arrière-plan, et la vitesse reste juste dans ce régime.

`live.php` interroge `data.php` toutes les *n* secondes. Le classement vient du
moteur officiel d'IANSEO
(`Obj_RankFactory::create('Abs')`, table `Individuals`), que le cœur recalcule à
chaque enregistrement de feuille de marque (`Qualification/UpdateQuals.php`) ou
de flèche ISK (`Qualification/UpdateArrow.php`). Le module ne calcule ni
n'écrit aucun score.

## Couleurs : lisible en plein jour

L'écran est conçu pour un vidéoprojecteur dans une salle éclairée : la lumière
ambiante s'ajoute à l'image et délave tout (il n'y a plus de vrai noir). Le
thème est donc clair :

- **noir sur blanc** pour les noms et les scores (le contraste le plus solide
  une fois l'image délavée) ;
- **grands aplats bleu foncé à texte blanc** pour l'en-tête, le pied d'écran et
  les titres d'épreuve ;
- pas de gris moyens ni de zébrures pâles, qui disparaissent en plein jour : les
  lignes ont toutes le même fond, séparées par un trait épais ;
- seul le podium est en couleur : pastilles pleines or, argent, bronze à texte
  noir ;
- avec plusieurs départs, une pastille de couleur par départ (D1 bleu, D2
  orange foncé, D3 vert, D4 violet) ; les archers en cours se repèrent à « En
  cours » en orange sous leur nom.

Toutes les couleurs sont des variables CSS en tête de `live.php` (`:root`).

## Rang non calculé

IANSEO stocke le rang dans `Individuals`, mais lit le score directement depuis
`Qualifications`. Des scores arrivés hors du flux normal (import, outil externe,
simulation) donnent donc un score juste avec un **rang à 0**. Dans ce cas :

- l'affichage laisse la colonne rang vide plutôt que de montrer un « 0 » faux ;
- la page de pilotage signale le nombre d'archers concernés ;
- le bouton **Recalculer le classement** relance le calcul officiel
  (`Obj_Rank_Abs::calculate()`, pour la distance 0 et chaque distance), c'est-à-dire
  exactement ce que fait le cœur après l'enregistrement d'une feuille de marque.

## Réglages

Menu **Sorties → Scores en direct**. Ils sont stockés dans `ModulesParameters`
sous le module `ianselp`, par tournoi : `events`, `scrollsec`, `refresh`, `rows`,
`dist`, `title`, `baseurl`, `showqr`. Aucune table n'est créée.

## Plusieurs départs

Seuls comptent les **premiers départs** des archers (`EnIndFEvent=1`) : c'est le
classement de la compétition. Les tirs supplémentaires (`EnIndFEvent=0`) ne sont
jamais affichés.

Quand le 2e départ commence, les archers du 1er sont terminés (60 flèches) et
ceux du 2e en cours (6 flèches). Les classer ensemble relègue les seconds tout
en bas. Dès qu'un archer d'un départ *antérieur* est terminé dans une épreuve
alors que d'autres tirent encore, l'épreuve est donc classée **à la volée N** :
N est la volée atteinte par les archers en cours (la plus basse, pour comparer
des archers comparables).

- Les archers du 1er départ y figurent avec leur score **après N volées**, comme
  s'ils venaient de tirer cette volée en même temps que ceux du 2e ; leur score
  final reste indiqué sous leur nom (« Score final : 570 »).
- Les archers en cours sont mis en évidence, avec leur avancement (« En cours ·
  volée 3/20 »). Chaque archer porte une pastille de départ (`D1`, `D2`).
- Le titre de l'épreuve précise « à la volée 3/20 ». Sur la page mobile, chaque
  carte indique le rang à cette volée (« À la volée 3 : 3e sur 5 · 1er : 87 pts
  (−3) »), en italique pour ne pas le confondre avec le rang officiel.
- Quand tout le monde a fini, on retrouve le classement officiel.

Le score à la volée N est relu dans les arrowstrings (`QuD<n>Arrowstring`, une
lettre par flèche). Seules les volées complètes comptent, les distances
s'enchaînent, et le classement se fait par score, puis ors, puis neufs. Les
volées par distance viennent de `DistanceInformation`.

Limites : le rang à la volée N est une indication, pas le classement officiel
(pas de barrage). Un archer dont les flèches n'ont pas été saisies une à une
(total par distance) ne peut pas être comparé : il est placé en fin de liste. Tant
qu'aucun archer en cours n'a terminé une volée, il reste masqué. L'affichage ne
change pas pour un concours à un seul départ, ni pour le classement d'une seule
distance.

## Page mobile pour les spectateurs

Un QR code s'affiche en bas de l'écran (touche **Q** : en grand). **En plein
écran** (touche **F** ou F11), le pied d'écran est masqué pour laisser plus de
place aux scores : le QR code n'est alors visible qu'avec la touche **Q**. Il ouvre
`mobile.php?tour=<ToId>` sur le téléphone : on tape un nom d'archer ou de club
(sans accent ni majuscule, plusieurs mots dans n'importe quel ordre).

Ce qui s'affiche, c'est **le classement de toute la catégorie de l'archer**,
l'archer en évidence (un score seul ne dit pas où il se situe face à ses
concurrents) : rang, nom, club, score, ors et neufs, départ et cible. S'il y a
plusieurs résultats, on touche l'archer voulu (« Retour » ramène à la liste) ;
s'il n'y en a qu'un, on va droit au classement. L'étoile garde l'archer dans le
téléphone (`localStorage`, par concours) : à la visite suivante, la page ouvre
directement le classement de la catégorie de chaque archer suivi, qui reste
mis en évidence. Les scores se rafraîchissent seuls toutes les 10 s au plus et
la ligne d'un archer clignote quand son score change.

- **Adresse.** Un téléphone ne peut pas atteindre `localhost`. Le réglage
  *Adresse pour les spectateurs* (`baseurl`, ex. `http://192.168.1.20`) donne
  l'adresse à encoder ; vide, le module prend celle de la requête, ou, si
  l'écran est ouvert via `localhost`, l'adresse réseau de la machine
  (`gethostbyname(gethostname())`). Elle peut désigner une mauvaise carte réseau
  (VPN, WSL) : vérifier l'adresse affichée dans la page de pilotage. Sans
  adresse utilisable, aucun QR code n'est affiché et la page de pilotage le
  signale.
- **Réseau.** Les téléphones doivent être sur le même Wi-Fi que le poste, ou le
  serveur doit être joignable depuis Internet. Sous Windows, le pare-feu doit
  autoriser Apache.
- **Charge.** `data.php` met sa réponse en cache 4 secondes dans le dossier
  temporaire (`sys_get_temp_dir()`) : cent téléphones déclenchent un seul calcul
  du classement. Le cache est vidé à l'enregistrement des réglages et au
  recalcul.
- **Qui apparaît.** Les archers du classement officiel (`EnIndFEvent=1`), dès
  leur première flèche (avec plusieurs départs, un archer du départ suivant
  apparaît à sa première volée complète). Les tirs supplémentaires n'y figurent
  pas.

## Affichage sur un autre poste

`live.php` accepte `?tour=<ToId>` et fonctionne sans session IANSEO :

    http://<ip-du-serveur>/Modules/Custom/ianselp/live.php?tour=123

Ajouter `&demo=1` pour un jeu de données fictives (réglage du vidéoprojecteur
avant le concours, sans toucher à la base).

Raccourcis clavier : **F** plein écran · **Espace** pause · **← →** épreuve
précédente / suivante · **Q** QR code en grand.

## Notes

- `live.php` et `data.php` ne demandent pas d'authentification : ce sont des
  résultats publics, et l'écran doit pouvoir tourner sur un poste sans session.
  `index.php`, lui, exige `AclOutput` (lecture, et écriture pour enregistrer).
- Ce dossier est distinct des modules de `loloz3/ianseo-addon` : la mise à jour
  GitHub de l'addon (`Modules/Custom/aide/github_update.php`) ne doit pas
  l'écraser. Ne pas le déplacer dans un des dossiers de l'addon.

## Licence

MIT — voir [LICENSE](LICENSE). Réutilisation, modification et redistribution
libres, y compris pour un autre club, à condition de conserver la notice de
copyright.

## Préparer les duels

Depuis **Aide Concours → Préparer les duels (sans PDF)**, vérifier que les
qualifications sont terminées et que tous les scores sont comparables. Ouvrir
le transfert vers Duels et confirmer le chargement dans l’appli privée
(une connexion à ChatGPT peut être nécessaire). Le transfert est de navigateur
à navigateur : noms, armes et résultats, sans numéro de licence.

Si l’ouverture ou la communication entre onglets est bloquée, télécharger le
classement .json et l’importer dans **Qualifications → Importer un classement
IANSEO**. Le PDF reste utilisable. Ne pas installer cette intégration sur un
serveur de concours en cours sans l’essayer sur une copie.


Avant l’envoi, cochez les âges (U13 à S3) et les armes souhaités. Choisissez
des tableaux par arme, classique + barebow avec poulies à part, ou un
tableau pour toutes les armes cochées. Choisissez ensuite hommes, femmes,
mixte ou hommes/femmes séparés. Les effectifs apparaissent avant l’envoi.
L’appli Duels reprend les groupes et permet de choisir le nombre de qualifiés
pour chacun ; un groupe de moins de deux archers ne génère pas de duel.
