# Présence à une séance

Ce complément ajoute la condition **Présence à une séance** dans **Restreindre l’accès → Ajouter une restriction**.
Dans Moodle 4.5 à 5.3, installez Attendance Journeys 1.3.0 (build 2026120807) ou une version ultérieure,
puis ajoutez ce complément sur le même site.

Pour ouvrir un devoir uniquement aux personnes présentes au jour 1, ajoutez la condition dans les paramètres du devoir.
Choisissez le jour 1 dans la liste, qui indique aussi le nom de l’activité d’assiduité, le parcours et la date. Le choix
apparaît lorsqu’au moins une séance du cours est sélectionnable par le formateur.

L’accès s’ouvre lorsqu’une présence complète est officiellement enregistrée. La clôture du parcours peut avoir lieu plus
tard. Une présence partielle, une exemption, une absence ou une autodéclaration en attente laisse l’accès fermé. Si une
correction invalide la présence, Moodle retire l’accès à la prochaine évaluation de la restriction. Les travaux déjà remis
restent conservés.

La condition peut être utilisée dans une activité ou une section et combinée aux autres restrictions Moodle. Vérifiez
les références après avoir copié ou restauré un cours, en particulier si le parcours ou l’activité d’assiduité ne faisait
pas partie de la sauvegarde. Une séance sans date, annulée, supprimée ou introuvable ne satisfait pas la condition.
