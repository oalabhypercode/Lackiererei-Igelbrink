<?php
/* Zugangsdaten für den Formularversand (formular.php).

   So einrichten:
   1. Bei IONOS ein eigenes Postfach für die Website anlegen, z. B. website@lackiertechnik-igelbrink.de.
   2. Diese Datei als igelbrink-formular.php speichern und unten Postfach und Passwort eintragen.
   3. Auf dem Netcup-Webhosting EINE EBENE ÜBER den Website-Ordner legen (neben httpdocs, nicht hinein).
      Dort ist sie aus dem Internet nicht erreichbar.

   Die ausgefüllte Datei nie ins Git-Projekt legen und nie per E-Mail oder Chat verschicken. */

return [
    // 'smtp' = Versand über das IONOS-Postfach (empfohlen, passt zu SPF der Domain), 'mail' = über den Netcup-Server
    'versand' => 'smtp',

    // Wohin die Nachrichten gehen. Bewerbungen können an eine eigene Adresse gehen, leer = gleiche Adresse.
    'empfaenger' => 'info@lackiertechnik-igelbrink.de',
    'empfaenger_bewerbung' => '',

    // Absender muss das Postfach sein, mit dem sich die Website anmeldet
    'absender' => 'website@lackiertechnik-igelbrink.de',
    'smtp_host' => 'smtp.ionos.de',
    'smtp_port' => 465,
    'smtp_benutzer' => 'website@lackiertechnik-igelbrink.de',
    'smtp_passwort' => 'HIER-PASSWORT-EINTRAGEN',
];
