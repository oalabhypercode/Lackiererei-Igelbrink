<?php
/* Zugangsdaten für den Formularversand (formular.php).

   So einrichten:
   1. Der Versand meldet sich mit dem Netcup-Postfach info@lackiertechnik-igelbrink.de an. website@ ist nur ein Alias
      ohne eigenes Passwort und kann sich nicht anmelden.
   2. Diese Datei als igelbrink-formular.php speichern und unten das Passwort des Postfachs eintragen.
   3. Auf dem Netcup-Webhosting EINE EBENE ÜBER den Website-Ordner legen (neben httpdocs, nicht hinein).
      Dort ist sie aus dem Internet nicht erreichbar.

   Die ausgefüllte Datei nie ins Git-Projekt legen und nie per E-Mail oder Chat verschicken. */

return [
    // 'smtp' = Versand über das Netcup-Postfach (empfohlen, passt zu SPF und DKIM der Domain), 'mail' = über den Webserver
    'versand' => 'smtp',

    // Wohin die Nachrichten gehen. Bewerbungen können an eine eigene Adresse gehen, leer = gleiche Adresse.
    'empfaenger' => 'info@lackiertechnik-igelbrink.de',
    'empfaenger_bewerbung' => '',

    // Absender muss das Postfach sein, mit dem sich die Website anmeldet
    'absender' => 'info@lackiertechnik-igelbrink.de',
    'smtp_host' => 'mxf9ba.netcup.net',
    'smtp_port' => 465,
    'smtp_benutzer' => 'info@lackiertechnik-igelbrink.de',
    'smtp_passwort' => 'HIER-PASSWORT-EINTRAGEN',
];
