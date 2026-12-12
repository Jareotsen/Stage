-- Supprime les participants fictifs (adresses @example.com) créés par contributions_fictives.sql.
-- Les votes reçus par leurs contributions partent avec elles (ON DELETE CASCADE).
START TRANSACTION;
DELETE FROM votes WHERE email_votant LIKE '%@example.com';
DELETE FROM contributions WHERE email_contributeur LIKE '%@example.com';
DELETE FROM citoyens WHERE email LIKE '%@example.com';
COMMIT;
