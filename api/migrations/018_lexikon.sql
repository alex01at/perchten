-- Vereins-Lexikon: kleine Lore-/Trivia-Einträge über echtes österreichisches Perchten-/
-- Krampus-Brauchtum, schrittweise freigeschaltet über das Vereinsansehen (clubs.reputation,
-- bereits bestehend, kumulativ, wird nie zurückgesetzt). min_reputation ist zugleich die
-- Schwelle fürs Entsperren UND die alleinige Sortierreihenfolge (kein separates sort_order -
-- zwei unabhängige Ordnungen könnten auseinanderlaufen und "höchste erreichte Stufe"
-- stillschweigend falsch berechnen). Gleichzeitig definiert diese Tabelle den "Vereinsrang"-
-- Namen (rank_name) - es gibt noch keinen eigenen Rang-Begriff im Spiel, dieser Katalog führt
-- ihn ein. Fixer Inhalt ohne Admin-UI, direkt per INSERT befüllt - gleiche Kategorie wie
-- mask_variants (013). Schwellenwerte sind Platzhalter-Spielbalance, noch nicht gegen die
-- echte Event-/Saison-Ansehen-Ökonomie kalibriert (siehe reward_reputation/bonus_reputation_*
-- in events/seasons, aktuell nur admin-konfiguriert ohne feste Default-Größe).
CREATE TABLE lexikon_entries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    min_reputation INT NOT NULL,
    rank_name VARCHAR(40) NOT NULL,
    title VARCHAR(100) NOT NULL,
    body TEXT NOT NULL,
    UNIQUE (min_reputation)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO lexikon_entries (min_reputation, rank_name, title, body) VALUES
(0, 'Neuer Verein', 'Was ist ein Percht?',
 'Perchten sind maskierte Gestalten aus dem alpenländischen Winterbrauchtum. Man unterscheidet schiache (hässliche, furchteinflößende) und schöne Perchten: Die Schiachperchten mit ihren wilden Masken und Fellen vertreiben den Winter und böse Geister, die Schönperchten ziehen in prächtig geschmückten Larven von Haus zu Haus und bringen Glück fürs neue Jahr.'),
(50, 'Anerkannter Verein', 'Die Rauhnächte',
 'Die Rauhnächte sind die zwölf Nächte zwischen dem 24. Dezember und dem 6. Jänner. In dieser Zeit soll laut Überlieferung Frau Percht umherziehen und nachsehen, ob die Spinnarbeit der Frauen fertig war - war sie es nicht, drohte Strafe. Die Perchtenläufe sind bis heute eng an diese Nächte gebunden.'),
(150, 'Respektierter Verein', 'Die Larve',
 'Die hölzerne Maske eines Perchten heißt Larve. Sie wird traditionell von Hand geschnitzt, oft aus Zirbenholz, und kann je nach Ausführung mehrere Kilogramm wiegen. In vielen Pässen schnitzen die Mitglieder ihre Larven selbst - ein Handwerk, das über Jahre weitergegeben wird.'),
(400, 'Bekannter Verein', 'Schellen und Glocken',
 'Große Schellen und Glocken, die Perchten und Krampusse am Gürtel oder Rücken tragen, sind Teil des Lärmbrauchs: Der Lärm soll den Winter und böse Geister vertreiben. Schellenrührer ziehen oft paarweise mit besonders schweren Glocken, deren Klang weit über die Dörfer hallt.'),
(800, 'Berühmter Verein', 'Krampus und Percht - zwei verschiedene Figuren',
 'Krampus und Percht werden oft verwechselt, sind aber eigenständige Figuren: Der Krampus ist der feste Begleiter des Heiligen Nikolaus und tritt an dessen Tag, dem 5. Dezember, auf. Perchten sind unabhängig davon an die Rauhnächte gebunden und ursprünglich eine eigene Gestalt zur Winteraustreibung, ohne Bezug zum Nikolaus.'),
(1500, 'Legendärer Verein', 'Pass und Verein',
 'Perchten organisieren sich traditionell in einem "Pass" - einer festen Gruppe, die gemeinsam Masken schnitzt, Kostüme pflegt und Nachwuchs einführt. Je nach Region unterscheiden sich Brauch und Auftritt stark: die Pinzgauer Tresterer etwa tanzen in fester Choreografie rund um den 6. Jänner, während der große Pongauer Perchtenlauf, abwechselnd in mehreren Gemeinden ausgetragen, auf eine Tradition bis ins 17. Jahrhundert zurückgeht.');
