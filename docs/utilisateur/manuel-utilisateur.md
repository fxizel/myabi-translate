# Manuel utilisateur de myabi-translate

myabi-translate permet de rechercher les termes myABI, de proposer des traductions et de suivre leur validation. Les termes et les traductions validées sont communs aux organisations. Votre organisation identifie votre contribution et les publications qui vous sont destinées.

Les captures utilisent uniquement des données fictives. Les parcours de traduction suivent les commandes d’ouverture, d’enregistrement, de fermeture et d’aide d’un dossier.

## 1. Se connecter et comprendre les rôles

Objectif : accéder aux fonctions autorisées pour votre compte.

1. Ouvrez l’adresse HTTPS officielle de votre instance myABI Translate, communiquée par votre organisation.
2. Sélectionnez **FR** dans **Langue de l’interface**.
3. Renseignez **Adresse e-mail** et **Mot de passe**.
4. Cliquez sur **Se connecter**.
5. Fournissez le second facteur si l’application le demande.

Résultat : le tableau de bord et les menus accessibles s’affichent.

Si vous utilisiez une adresse provisoire, mettez à jour votre favori et connectez-vous à l’adresse officielle avec votre compte habituel.

![Écran de connexion en français, sans identifiant ni mot de passe saisi](captures/01-connexion.png)

Figure 1 — Connexion à l’application.

| Rôle | Actions principales |
| --- | --- |
| Lecteur | Consulter les termes et les publications accessibles. |
| Traducteur | Envoyer des propositions et demander un arbitrage dans ses langues autorisées. |
| Validateur | Proposer, demander un arbitrage, valider et rejeter dans ses langues autorisées. |
| Gestionnaire | Valider et organiser les groupes, campagnes, imports, exports et publications. |
| Administrateur | Gérer les comptes et les organisations. |

Les rôles peuvent se cumuler. Le rôle Administrateur seul ne donne aucun droit de traduction ou de validation. Les menus et les actions dépendent de ces droits.

Le lien **Mot de passe oublié ?** permet de demander une réinitialisation. Utilisez **Déconnexion** pour fermer votre session.

## 2. Rechercher un terme et utiliser les filtres

Objectif : retrouver les termes utiles dans la langue cible choisie.

1. Ouvrez **Traductions**.
2. Sélectionnez **Français**, **Italien**, **Allemand** ou **Anglais** dans la barre des langues.
3. Laissez **Contient** sélectionné dans le menu à côté du champ et saisissez une clé ou un texte, par exemple « dossier ».
4. Choisissez les filtres utiles : **Type**, **Version myABI**, **État**, **Groupe de termes** ou **Campagne**.
5. Cliquez sur **Filtrer**, en bas du formulaire.

Le total des résultats s’affiche à côté des boutons. Le tableau liste les termes qui correspondent aux critères.

![Catalogue filtré sur le mot dossier en mode Contient, avec le type mRic-js et l’état À traduire](captures/02-catalogue-recherche.png)

Figure 2 — Recherche dans le catalogue commun.

**Sans groupe** retrouve les termes non classés. **Filtres complémentaires** donne accès au contexte, au tri et au nombre de résultats par page. **Réinitialiser** efface les critères, rétablit **Contient** et conserve la langue cible.

La langue cible est indépendante de la langue de l’interface. Vous pouvez travailler en italien avec des menus français.

Dans **Groupes de termes**, ouvrez un groupe et choisissez une langue. La colonne **État** indique où en est la traduction de l’attribut principal de chaque terme. **Ouvrir le catalogue** conserve le groupe et la langue sélectionnés.

### Chercher au début d’un champ

![Catalogue en mode Commence par avec le préfixe 730 / surligné dans la clé du seul résultat](captures/02a-recherche-commence-par.png)

Figure 2a — Résultat d’une recherche par préfixe.

1. Sélectionnez **Commence par** dans le menu à côté du champ de recherche.
2. Saisissez par exemple `730 /`, puis cliquez sur **Filtrer**.

Le filtre cherche au début de la **Clé myABI**, de la **Référence allemande** affichée ou de la **Valeur en vigueur** dans la langue cible. Il respecte les espaces et les signes saisis et surligne le début trouvé.

Pour retrouver aussi une clé comme `01X / T000730 / 100 / X000123`, sélectionnez **Contient**. Le mode **Début de clé**, dans le groupe **Avancé** du menu, limite la recherche au début de la clé myABI.

### Suivre l’état d’un terme

Dans **Traductions**, la colonne **État** indique où en est la traduction de l’attribut principal dans la langue choisie.
Avec le filtre **À traduire**, si l’attribut principal a déjà une traduction validée, la ligne indique les autres attributs encore à traduire et donne un lien vers chacun d’eux.

![Schéma des états de traduction. Proposer crée une proposition à l’état « Proposée ». Arbitrer enregistre une nouvelle proposition à l’état « À arbitrer » ou y place une proposition existante. Dans ces deux états, la proposition peut être validée ou faire l’objet d’un rejet motivé. Après un rejet, il est possible de soumettre une nouvelle proposition. Une traduction validée peut être publiée. Si la référence change, la traduction validée ou publiée passe à « À réviser » jusqu’à confirmation de la valeur ou validation d’une correction.](captures/schema-etat-traduction.png)

Le badge **Proposée** apparaît lorsqu’une proposition ordinaire est en attente sur le champ affiché et que sa valeur validée est absente. Le filtre **Proposée** retrouve les lignes portant ce badge. Le filtre **À traduire** inclut ces termes jusqu’à validation d’une valeur.

Le badge **À arbitrer** signale une proposition qui demande une décision explicite sur ce champ, même si une valeur est déjà en vigueur. Le filtre **À arbitrer** retrouve aussi les arbitrages secondaires, signalés près des liens vers les champs concernés. La fiche montre toutes les propositions et leur statut. L’état **Obsolète** reste prioritaire pour le terme entier.

### Retrouver un libellé proche

1. Saisissez votre texte, par exemple « dosier » ou « ouvrir dossier ».
2. Sélectionnez **Approximative** dans le menu à côté du champ.
3. Cliquez sur **Filtrer**.

La recherche porte sur les références identifiées comme allemandes, les valeurs en vigueur et les propositions en attente dans la langue cible. Les autres langues et les propositions rejetées ne fournissent pas de correspondance. Tous les filtres restent applicables.

Les correspondances habituelles apparaissent d'abord, puis les résultats proches par pertinence. Chaque terme compte une seule fois. Le badge **Approximative**, l'origine et le surlignage expliquent le résultat ; ils ne changent aucun état de validation. Si le texte se trouve dans un autre champ ou une autre proposition, la ligne conserve ses valeurs habituelles et ajoute un extrait nommé. **Voir la correspondance** ouvre le champ ou la proposition concernée.

L’élargissement commence à trois caractères hors espaces. Les guillemets imposent l’expression exacte. Par exemple, `"dosier"` retrouve l’orthographe saisie.

Si le délai est dépassé ou si l'index est indisponible, un message indique que seuls les résultats habituels du périmètre demandé sont affichés. Une modification confirmée reste enregistrée même si elle suspend l'approximatif ; le Gestionnaire doit alors faire réparer l'index. Si la recherche ne peut établir une liste complète, elle demande de préciser les filtres plutôt que d'afficher un total incomplet.

## 3. Consulter une fiche et son historique

### Lire les valeurs et leur provenance

Objectif : comprendre la référence, la traduction actuelle et les contributions existantes.

1. Cliquez sur une **Clé myABI** ou une **Référence allemande** dans le catalogue.
2. Consultez la **Valeur en vigueur** et son état.
3. Repérez les **Variables à conserver**, comme `{}`.
4. Dépliez **Valeurs importées** pour consulter les textes d’origine.
5. Parcourez **Propositions** pour lire les contributions et les décisions.

Résultat : vous distinguez la valeur validée des propositions encore en attente.

![Fiche du terme d’ouverture avec sa traduction validée et la variable à conserver](captures/03-fiche-terme.png)

Figure 3 — Référence allemande et traduction française validée.

**Présence dans les versions** indique les imports associés au terme. Certains formats comportent plusieurs attributs. Examinez chaque panneau concerné.

### Comparer deux révisions

Objectif : comprendre l’évolution d’un terme.

1. Descendez jusqu’à **Révisions**.
2. Choisissez **Révision de départ** et **Révision d’arrivée**.
3. Cliquez sur **Comparer**.
4. Consultez **Historique du terme** pour identifier les actions et leurs auteurs.

Résultat : les valeurs des deux révisions sont présentées côte à côte.

![Comparaison des révisions avant et après validation du libellé Enregistrer le dossier](captures/04-historique-revisions.png)

Figure 4 — Apparition de la traduction française dans la révision suivante.

Pour un contributeur autorisé, **Reprendre cette révision** prépare une nouvelle proposition. Cette action ne rétablit pas directement une ancienne valeur validée.

## 4. Proposer une traduction

Objectif : soumettre une traduction à examen.

Rôle requis : Traducteur, Validateur ou Gestionnaire autorisé dans la langue concernée.

1. Ouvrez la fiche du terme.
2. Choisissez la langue cible.
3. Renseignez **Nouvelle proposition**, par exemple « Enregistrer le dossier ».
4. Conservez toutes les variables de la référence, avec leur nombre d’occurrences.
5. Cliquez sur **Proposer**.

Résultat : la contribution reçoit l’état **Proposée**.

![Fiche du terme d’enregistrement avec une traduction saisie et le bouton Proposer](captures/05-proposer-traduction.png)

Figure 5 — Saisie d’une proposition française avant son envoi.

Une proposition envoyée n’est pas encore une traduction validée. La valeur en vigueur reste inchangée. Le catalogue permet aussi une saisie rapide lorsqu’aucune proposition n’est déjà en attente sur l’attribut affiché.

**Saisie non envoyée** signale un texte encore local à la page. Envoyez vos saisies avant de quitter l’écran. Une variable manquante bloque l’envoi.

Vous pouvez utiliser **Corriger la proposition** sur une contribution en attente qui vous appartient. Après un rejet, **Corriger ce rejet par une nouvelle proposition** conserve la décision précédente et prépare un nouvel envoi.

### Demander un arbitrage sur une proposition

Utilisez **À arbitrer** lorsqu’une proposition demande un examen particulier, par exemple quand plusieurs formulations vous paraissent possibles. L’état concerne cette proposition, pour un attribut et une langue. La valeur en vigueur continue de s’afficher pendant l’arbitrage.

1. Dans **Traductions**, choisissez la langue cible et trouvez le terme.
2. Si la ligne propose un champ de saisie, renseignez la traduction et cliquez sur **Arbitrer**, à gauche de **Proposer**.
3. La proposition est enregistrée au statut **À arbitrer**. Aucun motif n’est demandé.

![Saisie « Enregistrer le dossier » dans le catalogue, avec le bouton Arbitrer à gauche de Proposer](captures/05a-arbitrer-catalogue.png)

Figure 5a — Demande d’arbitrage depuis une saisie du catalogue.

Pour une proposition déjà enregistrée, cliquez sur **Arbitrer** dans sa ligne si l’action est affichée. Si plusieurs propositions existent, ouvrez la fiche et repérez la contribution par son attribut, sa langue et son texte dans **Propositions**, puis cliquez sur **Arbitrer**.

Pour agir sur plusieurs lignes du catalogue, saisissez les nouvelles traductions à envoyer et cochez les lignes concernées. Vous pouvez aussi cocher les lignes qui affichent une proposition en attente et le bouton **Arbitrer**. Cliquez sur **Arbitrer la sélection** et confirmez pour traiter les nouvelles saisies et les propositions déjà enregistrées en un seul envoi.

Vous pouvez utiliser **Corriger** avec vos droits habituels. La correction est historisée et la proposition reste **À arbitrer** jusqu’à sa validation ou son rejet.

### Joindre une capture à une proposition

Une capture permet de montrer le contexte du terme dans myABI. Elle est facultative, sans légende, et accompagne uniquement cette proposition, pour son attribut et sa langue.

1. Dans la fiche du terme ou le formulaire individuel d’une campagne, choisissez une image ou placez le focus sur **Coller une capture ici**, puis faites **Ctrl+V**. Le collage de texte dans la traduction reste inchangé.
2. Vérifiez l’aperçu et l’absence d’informations sensibles. Préparez le recadrage ou le masquage avec vos outils habituels avant l’ajout.
3. Envoyez explicitement la proposition. Une seule image PNG/JPEG est acceptée : **5 Mio (5 242 880 octets)**, 8 192 pixels par côté et 12 millions de pixels au total.

Tant que votre proposition est en attente, **Corriger** permet d’ajouter, remplacer ou retirer la capture, même sans changer le texte. Une proposition créée par saisie groupée peut être complétée dans sa fiche. Les propositions importées conservent leurs règles de reprise. Après validation ou rejet, l’image est conservée et ne peut plus être modifiée.

**Corriger le rejet** reprend automatiquement la capture avec aperçu. Vous pouvez la retirer ou la remplacer avant l’envoi ; la proposition rejetée et son image restent conservées indépendamment.

Cliquez sur une miniature dans la fiche, la validation ou la campagne pour agrandir l’image. Fermez-la avec la **croix en haut à droite**, un **clic autour de l’image** ou **Échap**. Le clavier permet aussi d’activer la croix ; le focus revient au lien d’origine après fermeture. Un clic sur l’image la laisse ouverte. Les personnes autorisées à consulter la proposition peuvent consulter sa capture.

En cas d’erreur, gardez le formulaire ouvert : le texte et l’aperçu sont conservés avec JavaScript. Après rechargement, sélectionnez à nouveau le fichier. Sans JavaScript, choisissez aussi l’action **Ajouter ou remplacer la capture**. En cas de conflit, relisez la fiche courante avant de recommencer. Après une erreur réseau, vérifiez si la proposition a été enregistrée avant de renvoyer. Une capture n’est jamais envoyée automatiquement par l’extension.

## 5. Participer à une campagne

Objectif : traiter les termes d’un travail collectif dans une langue définie.

Rôle requis : personne assignée, autorisée à traduire dans la langue de la campagne.

1. Ouvrez **Campagnes de traduction**, puis la campagne concernée.
2. Lisez **Description et consignes** et l’**Échéance**.
3. Repérez les termes **À traiter**.
4. Dépliez **Proposer**, saisissez le texte et cliquez sur **Proposer**.
5. Suivez le **Traitement dans la campagne**.

Résultat : le terme passe à **Proposition envoyée** et reste soumis à validation.

![Campagne avec 100 pour cent de travail effectué et aucune traduction encore confirmée](captures/06-campagne-proposition.png)

Figure 6 — Travail envoyé et traductions confirmées sont deux indicateurs distincts.

La campagne devient **Terminé** lorsque tous ses termes actifs sont confirmés. L’indicateur **Travail effectué** peut atteindre 100 % alors que des traductions restent à confirmer.

Dans une campagne, **Demander un arbitrage** concerne la participation du terme et exige un motif. Si la proposition suivie passe à **À arbitrer** depuis le catalogue ou la fiche, la participation reste **Proposition envoyée** tant que le rattachement est pertinent et que la proposition attend une décision.

## 6. Valider ou rejeter une proposition

Objectif : décider quelles propositions deviennent les traductions en vigueur.

Rôle requis : Validateur dans la langue concernée ou Gestionnaire.

1. Ouvrez **Validation** et choisissez la langue autorisée.
2. Filtrez les propositions à examiner.
3. Comparez la référence, la valeur en vigueur et la proposition.
4. Cochez les lignes retenues.
5. Choisissez **Valider** ou **Rejeter** dans **Décision**.
6. Pour un rejet, renseignez **Motif**.
7. Cliquez sur **Envoyer** et confirmez.

Résultat : la proposition devient **Validée** ou **Rejetée**.

![File de validation avec une proposition française sélectionnée et l’action Valider](captures/07-validation-proposition.png)

Figure 7 — Décision sur une sélection de propositions.

Une validation crée une révision. Un rejet conserve la valeur en vigueur.

Pour examiner une proposition individuellement, cliquez sur **Ouvrir**. Dans **Propositions**, utilisez **Valider** ou renseignez **Motif du rejet** et **Précisez le motif**, puis cliquez sur **Rejeter**.

Un Validateur ne peut pas valider sa propre proposition. Le Gestionnaire dispose d’une case **Dérogation du Gestionnaire** pour ce cas.

**Valider toutes les propositions filtrées** traite les propositions au statut **Proposée** comprises dans le périmètre annoncé, au-delà des lignes cochées. Examinez le bilan des exclusions.

Pour demander un arbitrage sur plusieurs propositions en attente depuis **Validation**, cochez-les et choisissez **Arbitrer** dans **Décision**. Cliquez sur **Envoyer** et confirmez. Les propositions sélectionnées passent à **À arbitrer** sans motif.

### Traiter les propositions à arbitrer

1. Dans **Validation**, choisissez la langue et le filtre **À arbitrer**, puis cliquez sur **Filtrer**.
2. Cliquez sur **Ouvrir** pour examiner une proposition dans sa fiche, ou cochez les propositions à traiter ensemble.
3. Validez la proposition retenue ou rejetez-la avec un motif. Pour une sélection, choisissez l’action dans **Décision**, cliquez sur **Envoyer** et confirmez.

![File Validation filtrée sur À arbitrer, avec une proposition cochée, le bouton Envoyer actif et la validation générale désactivée](captures/07a-decider-arbitrage.png)

Figure 7a — Validation d’une proposition à arbitrer sélectionnée explicitement.

Le filtre affiche les propositions à examiner. Une décision en lot porte sur les lignes cochées. **Valider toutes les propositions filtrées** et la validation initiale d’un import excluent les propositions **À arbitrer**.

Si plusieurs propositions concernent le même terme, le même attribut et la même langue, rejetez avec un motif les autres propositions **À arbitrer** avant de valider celle que vous retenez.

## 7. Organiser les groupes et les campagnes

Rôle requis : Gestionnaire.

### Classer les termes

Objectif : réunir des termes par sujet.

1. Dans **Groupes de termes**, cliquez sur **Créer un groupe**.
2. Renseignez **Titre**, **Description** et **Couleur**, puis cliquez sur **Enregistrer**.
3. Dans **Traductions**, cochez les termes et choisissez le groupe dans **Composer et classer la sélection**.
4. Cliquez sur **Affecter au groupe** et confirmez.

Résultat : les termes sont classés dans le groupe choisi.

### Préparer le travail collectif

Objectif : attribuer un ensemble de termes à des contributeurs.

1. Dans **Campagnes de traduction**, cliquez sur **Créer une campagne**.
2. Renseignez le titre, les consignes, la langue, l’objectif et l’échéance.
3. Choisissez les **Personnes assignées** et les **Groupes synchronisés**.
4. Cliquez sur **Enregistrer**, examinez le bilan d’admission, puis cliquez sur **Démarrer**.

Résultat : la campagne passe de **À faire** à **En cours**.

![Formulaire de campagne française avec un traducteur assigné et un groupe synchronisé](captures/08-organiser-campagne.png)

Figure 8 — Préparation d’une campagne de traduction.

Le démarrage exige au moins un terme actif et une personne autorisée. La première admission verrouille la langue et l’objectif. Les groupes restent synchronisés jusqu’à la fin de la campagne.

## 8. Importer un fichier DEVCONF

Objectif : intégrer un fichier source après contrôle.

Rôle requis : Gestionnaire.

1. Ouvrez **Imports**.
2. Choisissez **Version myABI**, **Type** et **Origine du fichier**.
3. Pour une origine organisationnelle, précisez l’**Organisation d’origine**.
4. Sélectionnez le fichier et cliquez sur **Analyser**.
5. Attendez **Analyse terminée**, puis examinez erreurs, avertissements et collisions.
6. Cliquez sur **Appliquer l’import** et confirmez.

Résultat : l’import **Appliqué** alimente les propositions admissibles.

![Rapport d’analyse DEVCONF avec quatre nouveaux termes et aucune anomalie](captures/09-import-devconf-analyse.png)

Figure 9 — Analyse à blanc avant application.

L’analyse ne modifie aucun terme. L’application de l’import ne valide pas les traductions. La validation reste une décision distincte.

Examinez les erreurs bloquantes avant de poursuivre. **Rapport CSV** fournit le détail des contrôles. Si aucune version n’existe, créez-la dans **Publications**, avec **Créer la version**, avant l’import.

## 9. Exporter et télécharger une publication

### Télécharger un export courant

Objectif : obtenir le CSV DEVCONF actuel d’un type, avec la possibilité de limiter l’export à des groupes de termes.

Rôle requis : Gestionnaire.

1. Ouvrez **Exports**.
2. Choisissez **Type** et **Version myABI**.
3. Dans **Groupes de termes**, cliquez sur **Choisir les groupes**. Au besoin, saisissez une partie du nom dans **Rechercher** pour retrouver un groupe. Cochez un ou plusieurs groupes, y compris les groupes marqués **Archivé**.
4. Vérifiez le total affiché à côté de **Télécharger le CSV**. Dans la liste, le nombre à droite de chaque groupe indique combien de termes du type choisi lui appartiennent.
5. Cliquez sur **Télécharger le CSV**.

Le CSV contient toutes les langues des termes du type qui appartiennent à l’un des groupes cochés. Pour retirer un groupe, décochez-le ou cliquez sur la croix à côté de son nom. **Tout effacer** rétablit l’export de tous les termes du type, y compris ceux qui sont sans groupe. Si aucun terme ne correspond aux groupes cochés, le bouton de téléchargement est désactivé. Choisissez un autre groupe ou effacez la sélection.

![Écran Exports avec deux groupes cochés et deux termes à exporter pour le type mRic-js](captures/10-export-csv.png)

Figure 10 — Export du type mRic-js limité aux groupes Adresses et Courriers.

L’export utilise les traductions validées et les valeurs importées de repli pour les cellules non validées. Il ne crée aucune publication.

### Télécharger un ensemble figé

Objectif : récupérer les fichiers d’une publication destinée à votre organisation.

1. Ouvrez **Publications**.
2. Ouvrez la publication accessible et vérifiez l’état **Publiée**.
3. Consultez sa note et sa couverture.
4. Cliquez sur **Télécharger** dans le panneau de votre organisation.

Résultat : vous recevez une archive ZIP contenant les fichiers figés.

![Publication publiée avec son destinataire, son téléchargement et la couverture des langues](captures/11-publication-telechargement.png)

Figure 11 — Publication accessible au compte lecteur destinataire.

Le Gestionnaire crée une publication en choisissant une version et les types, puis **Publier**. Le formulaire cible les organisations actives. La construction peut prendre du temps.

La publication retient les termes ayant au moins une traduction validée. Les autres cellules cibles restent vides. Les références sont préservées. Les décisions ultérieures ne modifient pas les fichiers déjà figés.

## 10. Régler son profil et son affichage

Objectif : adapter vos préférences et vérifier vos droits.

1. Cliquez sur votre nom pour ouvrir **Mon profil**.
2. Consultez votre organisation et vos rôles.
3. Choisissez **Langue de l’interface**.
4. Réglez **Recevoir le résumé quotidien par e-mail**, puis cliquez sur **Enregistrer**.
5. Dans **Traductions**, utilisez **Colonnes affichées** pour afficher ou masquer **Clé myABI** et **État**.

Résultat : vos préférences sont enregistrées.

![Profil fictif avec la langue française, le résumé quotidien et les champs de mot de passe vides](captures/12-profil-preferences.png)

Figure 12 — Préférences du compte traducteur.

**Modifier mon mot de passe** exige le mot de passe actuel et la confirmation du nouveau. Les autres sessions sont déconnectées. Le résumé quotidien dépend du service d’envoi configuré.

## 11. Utiliser l’extension dans Chrome

**myABI Translation Inspector** retrouve dans le référentiel un texte affiché dans MyAB. Elle ne modifie pas MyAB. L’ouverture d’une fiche conserve les droits et les langues autorisées de votre compte.

Demandez au responsable les adresses de connexion.

### Installer dans Chrome

Objectif : rendre l’inspecteur disponible dans Chrome.

1. Dans Chrome, ouvrez la [fiche myABI Translation Inspector sur le Chrome Web Store](https://chromewebstore.google.com/detail/kejepilmnmpmimbeghjodhkgedjipifn).
2. Cliquez sur **Ajouter à Chrome**, puis confirmez avec **Ajouter l’extension**.
3. Dans le menu **Extensions** de Chrome, épinglez **myABI Translation Inspector** dans la barre d’outils.

Résultat : l’extension apparaît parmi les extensions installées.

### Configurer l’accès au référentiel

Objectif : relier l’extension à votre compte personnel.

1. Cliquez sur votre nom pour ouvrir **Mon profil**, puis descendez jusqu’à **Extension navigateur**.
2. Renseignez **Nom du jeton** (par exemple « Chrome — poste de travail ») et **Durée en jours** (de 1 à 30), puis cliquez sur **Créer un jeton**.
3. Si une confirmation est demandée, confirmez votre mot de passe, puis reprenez la création depuis le profil.
4. Copiez immédiatement le jeton affiché. Dans l’extension, utilisez **Ouvrir les paramètres** et collez-le dans **Token / clé API**. Le référentiel ne l’affichera plus.
5. Dans **Service de recherche**, choisissez **Référentiel réel (contrat v2)**.
6. Renseignez l’**URL de l’API** fournie et les **Domaines myABI autorisés**, un par ligne.
7. Choisissez **Français** pour **Langue de l’interface** et vérifiez **Langue du texte inspecté**.
8. Cliquez sur **Enregistrer**, acceptez les autorisations demandées, puis utilisez **Tester la connexion**.

Résultat : l’extension peut rechercher avec les droits de votre compte.

![Section Extension navigateur du profil avec un nom de jeton d’exemple, une durée de 30 jours et le bouton Créer un jeton](captures/13-creation-jeton-extension.png)

Figure 13 — Création d’un jeton personnel depuis la section Extension navigateur du profil.

L’adresse HTTPS de l’API se termine par `/api/browser-extension`. **Test uniquement : résultats fictifs** ne consulte pas votre référentiel. La langue du panneau est indépendante de celle du texte recherché et de la langue cible de la fiche.

Si l’extension est déjà configurée avec une adresse provisoire, remplacez l’**URL de l’API** par celle communiquée pour le domaine officiel. Si l’extension demande un jeton pour cette adresse, saisissez votre jeton personnel ou créez-en un depuis **Mon profil**. Cliquez sur **Enregistrer**, acceptez les autorisations demandées, puis utilisez **Tester la connexion**.

### Retrouver une traduction depuis MyAB

Objectif : ouvrir la fiche correspondant à un libellé affiché dans MyABI.

1. Rechargez l’onglet myABI après la configuration.
2. Cliquez sur l’icône de l’extension et activez **Mode inspecteur**. Le raccourci par défaut est **Alt + Maj + M**.
3. Maintenez **Alt** et cliquez sur le texte, par exemple « Enregistrer le dossier ».
4. Examinez les correspondances, puis cliquez sur **Ouvrir la traduction**.

Résultat : la fiche s’ouvre dans le référentiel, avec votre connexion habituelle.

Si plusieurs correspondances sont proposées, comparez leur clé, leur référence et leur attribut. **Rechercher manuellement dans l’application** permet de poursuivre la recherche. **Copier la clé** permet de transmettre l’identifiant du terme.

**Échap** ferme le panneau. Pour arrêter l’inspection, désactivez **Mode inspecteur**. Une proposition envoyée depuis la fiche suit la validation habituelle. **Signaler cette correspondance comme correcte**, lorsqu’il est disponible, ne valide aucune traduction.

### Renouveler ou retirer l’accès

Objectif : remplacer un jeton expiré ou supprimer un accès.

1. Créez un nouveau jeton dans **Mon profil**.
2. Remplacez le jeton dans les paramètres de l’extension et cliquez sur **Enregistrer**.
3. Dans **Extension navigateur**, cliquez sur **Révoquer** pour l’ancien jeton.

Résultat : l’ancien jeton ne permet plus d’interroger le référentiel.

Un jeton expire au plus tard après 30 jours. **Session du navigateur uniquement (à ressaisir)** impose de le saisir de nouveau après fermeture du navigateur. Ne partagez pas votre jeton.

En cas de refus d’authentification, vérifiez le jeton. En cas d’accès refusé, vérifiez les droits indiqués par le message. Pour un domaine non autorisé, utilisez **Ouvrir les paramètres**, vérifiez le domaine, enregistrez et rechargez MyAB.
