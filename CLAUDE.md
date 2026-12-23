# jan-curry-site : consignes pour Claude

Extension WordPress « Jan Curry Publications » du site https://jan-curry.ch/. Présentation dans `README.md`.

## Règles propres à ce dépôt

- **Un push sur `main` avec une version plus récente peut mettre le site à jour** : l'extension lit sa version sur cette branche (`jan-curry-publications/includes/class-jcp-updater.php`). WordPress la propose, ou l'installe seul si les mises à jour automatiques sont activées (cycle de 12 heures).
- Incrémenter ensemble l'en-tête `Version` et la constante `JCP_VERSION` de `jan-curry-publications/jan-curry-publications.php`, puis `php -l`.
- Le jeton GitHub de lecture se règle dans WordPress, par David. Il n'apparaît jamais dans le dépôt ni dans la conversation.
- Déploiement immédiat (1.5.0, `jan-curry-publications/includes/deploy.php`), seule exception à « Claude ne se connecte jamais » : `POST /wp-json/jcp/v1/deploy` installe la version de `main` sans attendre, `GET` donne la version installée. La clé (`X-JCP-Key`) est saisie par David comme secret réseau de l'environnement (hôte jan-curry.ch) : elle n'apparaît jamais dans le dépôt ni dans la conversation. Sans ce secret, ne rien tenter : le dire à David, qui lance la mise à jour dans WordPress.
- Aucun workflow ici : le contrôle après un push se fait par ce `GET`, pas par `gh run list`.
- Pas de journal : le message de commit en tient lieu.

## Règles communes

Bloc commun 1.0.1 (23.12.2026), identique dans tous les dépôts de David. Une règle propre au dépôt l'emporte.

- **Début** : `git pull`, `git log --oneline | head -15`, dernière entrée du journal. Si le message contient une demande, la traiter. Sinon, résumer ce qu'une autre instance a fait récemment et attendre.
- **Autres instances** (deux comptes Claude) : prévenir David si une session travaille sur les mêmes fichiers. Comprendre un travail avant de le supprimer. `git pull` avant chaque push, garder les deux apports, jamais de `git push --force`.
- **Mise en ligne** : fini et testé = un seul push sur `main` par tâche (minutes GitHub limitées, sauf panne ou faille à corriger tout de suite), sans demander, puis contrôle (`gh run list`, `gh run view <id> --log`) et résultat à David. Demander avant : effacer des fichiers ou des données, changer la structure de la base, modifier un workflow de mise en ligne, en ajouter un planifié (donner son coût en minutes), pousser un travail non testé.
- **Secrets et données** : aucun mot de passe, jeton, clé ni donnée réelle d'étudiant·e ou de participant·e dans le dépôt. Un secret collé par David : le refuser et lui demander de le révoquer. Claude ne se connecte jamais à un serveur ni à WordPress.
- **Livraison** : version incrémentée, entrée en haut du journal, zip complet et page Artifact privée avec un bouton « Télécharger » par fichier.
- **Style** : réponses en français, simples et concises, avec une pointe d'humour (jamais dans les productions). David n'est pas développeur : lui dire exactement quoi faire, une étape à la fois. Pas de tirets cadratins ni de points-virgules, décimales avec un point, `%` collé au nombre, anglais britannique, sans empattement, aplats sans dégradé.
- **E-mails d'un site** : HTML soigné (styles en ligne, tableaux, 600 px au plus, mode sombre), version texte, rendu vérifié en captures.
- **Dépôt inaccessible** : essayer `add_repo`. En cas d'échec, dire à David pourquoi et comment autoriser le dépôt. La phrase « Attention, cette demande doit être faite dans Claude Code. » ne sert que hors de Claude Code.
- **Deux échecs sur le même problème** : proposer à David de passer à Fable.
