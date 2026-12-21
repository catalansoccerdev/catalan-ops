-- Dream Team cards in Ops are only open to the logins in setting dt_access_users (user ids, comma separated).
-- Matt, 14 Nov 2026: Ben Thornton and Ollie Clarke. Changed later on the Cards page (Who can open Cards).
INSERT IGNORE INTO settings (k, v)
SELECT 'dt_access_users', GROUP_CONCAT(id ORDER BY id SEPARATOR ',')
FROM users
WHERE email IN ('ben@catalansoccer.com', 'ollie@catalansoccer.com');
