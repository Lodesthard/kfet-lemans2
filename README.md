# Le site de la kfet de l'ENSIM !

Bien que pas incroyable, voici le site de notre chère Kfet qui nous permet de payer directement sans devoir faire des
Lydia toutes les 7 secondes.

Ce site a été réalisé par :
- Tom de Pasquale • _Développement, design, base de donnée et serveur_
- Aksel Vaillant • _Développement et design_
- Maël Pénicaud • _Tests et gestion du serveur_
- Numa Gallipot • _Infographie_

# Mise à jour du site

Le site est hébergé sur InfinityFree. Chaque commit sur la branche `main` le met à jour automatiquement, grâce au
workflow `.github/workflows/deploy.yml`. Le résultat est visible dans l'onglet *Actions* de GitHub.

Le workflow a besoin de ces secrets (*Settings > Secrets and variables > Actions*) :

| Secret | Valeur |
| --- | --- |
| `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` | Section *FTP Details* du compte InfinityFree |
| `DB_HOST`, `DB_USER`, `DB_PASSWORD`, `DB_NAME` | Section *MySQL Databases* du compte InfinityFree |
| `SMTP_USER`, `SMTP_PASS` | Compte Gmail qui envoie les sauvegardes, et son *mot de passe d'application* (voir plus bas) |
| `MAIL_TO` | Destinataires des sauvegardes, séparés par des virgules |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_FROM` | Facultatifs : `smtp.gmail.com`, `587` et `SMTP_USER` par défaut |

La variable `FTP_SERVER_DIR` (onglet *Variables*) est facultative : c'est le dossier du site, `htdocs/` par défaut.

Les photos ajoutées depuis le site restent sur le serveur : elles ne sont ni dans Git, ni effacées par une mise à jour.

# Sauvegardes

Le site sauvegarde la base de données chaque semaine, à l'ouverture de la page d'accueil, l'envoie par mail aux adresses
de `MAIL_TO`, et garde les 26 dernières sauvegardes. Les admins les téléchargent depuis le menu *Sauvegardes*, qui montre
aussi l'état du dernier envoi et permet de renvoyer la dernière sauvegarde. Pour en restaurer une, importer le fichier
`.sql.gz` dans phpMyAdmin : **les données actuelles sont alors remplacées**.

InfinityFree bloque la fonction `mail()` de PHP : le site passe par le serveur SMTP de Gmail (port 587). Pour le configurer :
1. Sur le compte Gmail qui enverra les mails, activer la validation en deux étapes
2. Créer un mot de passe d'application : *Compte Google > Sécurité > Mots de passe des applications*
3. Le mettre dans le secret `SMTP_PASS`, l'adresse Gmail dans `SMTP_USER`, les destinataires dans `MAIL_TO`, puis relancer le
   workflow (*Actions > Deploy to InfinityFree > Run workflow*)

Si le compte qui envoie est aussi destinataire, Gmail peut ranger le mail dans *Messages envoyés* au lieu de la boîte de réception.

# Structure de la base de données

`kfet.sql` décrit les tables. Après chaque déploiement, le site compare la base à ce fichier et ajoute ce qui manque : tables,
colonnes, index, moteur. Pour changer la structure, il suffit donc de modifier les `CREATE TABLE` de `kfet.sql`.
Rien n'est jamais supprimé, et MySQL refuse une modification qui perdrait des données (texte raccourci ...) : elle est alors
affichée sur la page *Sauvegardes*. Une colonne renommée dans `kfet.sql` est ajoutée comme nouvelle colonne : copier les données
à la main dans phpMyAdmin.

Seule la structure est envoyée sur le serveur, jamais les `INSERT` de `kfet.sql`.

# Connexion lente

La Kfet capte mal, le site est fait pour :
- Une commande ou une recharge porte un identifiant unique : envoyée deux fois (double appui, réponse perdue, page rechargée),
  elle n'est payée qu'une fois. Si le réseau coupe, la commande est renvoyée automatiquement, sans risque.
- Les fichiers CSS, JS et images sont gardés par le navigateur : une fois la première visite faite, une page ne télécharge
  presque plus que son HTML. Les photos des rayons ne sont chargées qu'à leur ouverture.
- Les photos ajoutées depuis le site sont réduites à 1000 pixels.

# Plugins et *toolkits* utilisés

- [Bootstrap v4.5.2](https://getbootstrap.com/)
- [Fast table filter v26.11.2018](https://www.jqueryscript.net/table/fast-table-filter.html)
- [Iconic](https://useiconic.com/open)
- [jQuery v3.5.1](https://jquery.com/)
- [Popper v1.16](https://popper.js.org/)
- [Sort Element v0.11](https://github.com/padolsey-archive/jquery.fn/tree/master/sortElements)
- [Validation v1.19.3](https://jqueryvalidation.org/)
- [X-editable v1.5.3](https://github.com/vitalets/x-editable)
- [X-editable-file v1.0](https://github.com/SUKOHI/x-editable-file)

### Note :
X-editable fonctionne correctement avec bootstrap-4. Le plugin X-editable-file a été modifié pour fonctionner lui aussi 
avec bootstrap-4.
