-- Berechtigungsrolle "Kassier": zusaetzlich zum Obmann darf ein benannter Kassier Bewerbungen
-- entscheiden und Ausruestung/Inventar verwalten (siehe GameEngine::lockOwnClubAsAdmin()). Bewusst
-- eine eigene Spalte statt club_members.role zu missbrauchen - role ist die Kostuem-/
-- Funktionsrolle (Treiber/Kappler/...) und hat nichts mit Admin-Rechten zu tun.
ALTER TABLE club_members
    ADD COLUMN permission ENUM('mitglied', 'kassier') NOT NULL DEFAULT 'mitglied';
