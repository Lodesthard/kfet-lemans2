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

Deux variables sont facultatives (onglet *Variables*) : `FTP_PROTOCOL` (`ftps` par défaut, ou `ftp`) et `FTP_SERVER_DIR`
(`htdocs/` par défaut).

Les photos ajoutées depuis le site restent sur le serveur : elles ne sont ni dans Git, ni effacées par une mise à jour.

# Sauvegardes

Le site sauvegarde la base de données toutes les 2 semaines, à l'ouverture de la page d'accueil, et garde les 12 dernières
sauvegardes. Les admins les téléchargent depuis le menu *Sauvegardes*. Pour en restaurer une, importer le fichier `.sql.gz`
dans phpMyAdmin : **les données actuelles sont alors remplacées**.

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
