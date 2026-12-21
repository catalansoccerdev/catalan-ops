-- Mega Cards: a team for every card (used by the team picker on the shop) and the members code.

ALTER TABLE mega_cards ADD COLUMN team VARCHAR(80) NOT NULL DEFAULT '' AFTER subtitle;

UPDATE mega_cards SET team = 'AC Milan' WHERE team = '' AND image IN ('mc-cat-25-luka-modric.jpg', 'mc-cat-49-kaka.jpg', 'mc-cat-54-paolo-maldini.jpg');
UPDATE mega_cards SET team = 'AS Roma' WHERE team = '' AND image IN ('mc-cat-55-cafu.jpg');
UPDATE mega_cards SET team = 'Ajax' WHERE team = '' AND image IN ('mc-cat-52-johan-cruyff.jpg');
UPDATE mega_cards SET team = 'Al Nassr' WHERE team = '' AND image IN ('mc-cat-02-cristiano-ronaldo.jpg');
UPDATE mega_cards SET team = 'Arsenal' WHERE team = '' AND image IN ('mc-cat-08-bukayo-saka.jpg', 'mc-cat-19-declan-rice.jpg', 'mc-cat-39-max-dowman.jpg', 'mc-cat-40-ethan-nwaneri.jpg', 'mc-exp-pl04-martin-degaard.jpg', 'mc-exp-pl05-eberechi-eze.jpg', 'mc-exp-pl06-viktor-gyokeres.jpg', 'mc-cat-44-thierry-henry.jpg', 'mc-cat-68-dennis-bergkamp.jpg');
UPDATE mega_cards SET team = 'Aston Villa' WHERE team = '' AND image IN ('mc-exp-pl23-nicolas-jackson.jpg', 'mc-exp-pl24-alejandro-garnacho.jpg');
UPDATE mega_cards SET team = 'Barcelona' WHERE team = '' AND image IN ('mc-exp-s04-neymar-jr-blaugrana-magic.jpg', 'mc-exp-s07-ronaldinho-street-magic.jpg', 'mc-cat-03-lamine-yamal.jpg', 'mc-cat-14-raphinha.jpg', 'mc-cat-17-pedri.jpg', 'mc-cat-20-rodri.jpg', 'mc-cat-37-pau-cubarsi.jpg', 'mc-cat-41-ronaldinho.jpg', 'mc-cat-56-carles-puyol.jpg', 'mc-cat-62-xavi-hernandez.jpg', 'mc-cat-63-andres-iniesta.jpg', 'mc-cat-66-samuel-etoo.jpg');
UPDATE mega_cards SET team = 'Bayern Munich' WHERE team = '' AND image IN ('mc-cat-11-harry-kane.jpg', 'mc-cat-15-jamal-musiala.jpg', 'mc-cat-21-michael-olise.jpg', 'mc-cat-38-lennart-karl.jpg');
UPDATE mega_cards SET team = 'Bournemouth' WHERE team = '' AND image IN ('mc-exp-pl27-evanilson.jpg', 'mc-exp-pl28-marcus-tavernier.jpg');
UPDATE mega_cards SET team = 'Brazil' WHERE team = '' AND image IN ('mc-exp-s03-neymar-jr-samba-neon.jpg');
UPDATE mega_cards SET team = 'Brentford' WHERE team = '' AND image IN ('mc-exp-pl29-igor-thiago.jpg', 'mc-exp-pl30-mikkel-damsgaard.jpg');
UPDATE mega_cards SET team = 'Brighton & Hove Albion' WHERE team = '' AND image IN ('mc-exp-pl25-kaoru-mitoma.jpg', 'mc-exp-pl26-yankuba-minteh.jpg');
UPDATE mega_cards SET team = 'Chelsea' WHERE team = '' AND image IN ('mc-cat-07-cole-palmer.jpg', 'mc-cat-32-estevao-willian.jpg', 'mc-exp-pl16-joao-pedro.jpg', 'mc-exp-pl17-moises-caicedo.jpg', 'mc-exp-pl18-morgan-rogers.jpg', 'mc-cat-59-frank-lampard.jpg', 'mc-cat-65-didier-drogba.jpg');
UPDATE mega_cards SET team = 'Chicago Fire' WHERE team = '' AND image IN ('mc-cat-24-robert-lewandowski.jpg');
UPDATE mega_cards SET team = 'Coventry City' WHERE team = '' AND image IN ('mc-exp-pl41-jack-rudoni.jpg', 'mc-exp-pl42-gustavo-hamer.jpg');
UPDATE mega_cards SET team = 'Crystal Palace' WHERE team = '' AND image IN ('mc-exp-pl31-jean-philippe-mateta.jpg', 'mc-exp-pl32-ismaila-sarr.jpg');
UPDATE mega_cards SET team = 'Everton' WHERE team = '' AND image IN ('mc-exp-pl13-jack-grealish.jpg', 'mc-exp-pl14-jordan-pickford.jpg', 'mc-exp-pl15-kiernan-dewsbury-hall.jpg');
UPDATE mega_cards SET team = 'Fulham' WHERE team = '' AND image IN ('mc-exp-pl33-alex-iwobi.jpg', 'mc-exp-pl34-emile-smith-rowe.jpg');
UPDATE mega_cards SET team = 'Hull City' WHERE team = '' AND image IN ('mc-exp-pl43-joe-gelhardt.jpg', 'mc-exp-pl44-oliver-mcburnie.jpg');
UPDATE mega_cards SET team = 'Inter Milan' WHERE team = '' AND image IN ('mc-cat-42-ronaldo-nazario.jpg');
UPDATE mega_cards SET team = 'Ipswich Town' WHERE team = '' AND image IN ('mc-exp-pl45-julio-enciso.jpg', 'mc-exp-pl46-jaden-philogene.jpg');
UPDATE mega_cards SET team = 'Juventus' WHERE team = '' AND image IN ('mc-cat-35-kenan-yldz.jpg', 'mc-cat-61-andrea-pirlo.jpg', 'mc-cat-69-gianluigi-buffon.jpg');
UPDATE mega_cards SET team = 'Leeds United' WHERE team = '' AND image IN ('mc-lse-s01-billy-bremner-black-gold.jpg', 'mc-lse-s02-tony-yeboah-thunderstrike.jpg', 'mc-lse-s03-lucas-radebe-platinum.jpg', 'mc-lse-s04-pablo-hernandez-golden-touch.jpg', 'mc-lse-s05-ethan-ampadu-floodlight.jpg', 'mc-lee-c01-james-trafford.jpg', 'mc-lee-c04-jayden-bogle.jpg', 'mc-lee-c05-gabriel-gudmundsson.jpg', 'mc-lee-c02-ethan-ampadu.jpg', 'mc-lee-c03-joe-rodon.jpg', 'mc-exp-pl40-daniel-james.jpg', 'mc-exp-pl39-dominic-calvert-lewin.jpg', 'mc-lee-c06-harry-wilson.jpg', 'mc-lee-c07-brenden-aaronson.jpg', 'mc-lee-c08-lukas-nmecha.jpg', 'mc-lee-c09-jaka-bijol.jpg', 'mc-lee-c10-anton-stach.jpg', 'mc-lee-c11-noah-okafor.jpg', 'mc-lee-c12-ao-tanaka.jpg', 'mc-lee-l01-billy-bremner.jpg', 'mc-lee-l02-john-charles.jpg', 'mc-lee-l03-norman-hunter.jpg', 'mc-lee-l04-jack-charlton.jpg', 'mc-lee-l05-peter-lorimer.jpg', 'mc-lee-l06-eddie-gray.jpg', 'mc-lee-l07-allan-clarke.jpg', 'mc-lee-l08-johnny-giles.jpg', 'mc-lee-l09-gordon-strachan.jpg', 'mc-lee-l10-gary-speed.jpg', 'mc-lee-l11-lucas-radebe.jpg', 'mc-lee-l12-tony-yeboah.jpg', 'mc-lee-l13-mark-viduka.jpg', 'mc-lee-l14-jermaine-beckford.jpg', 'mc-lee-l15-pablo-hernandez.jpg', 'mc-lee-l16-gary-kelly.jpg');
UPDATE mega_cards SET team = 'Liverpool' WHERE team = '' AND image IN ('mc-cat-16-florian-wirtz.jpg', 'mc-cat-26-virgil-van-dijk.jpg', 'mc-cat-30-alisson-becker.jpg', 'mc-exp-pl19-alexander-isak.jpg', 'mc-exp-pl20-hugo-ekitike.jpg', 'mc-cat-58-steven-gerrard.jpg');
UPDATE mega_cards SET team = 'Manchester City' WHERE team = '' AND image IN ('mc-exp-s06-erling-haaland-icebreaker.jpg', 'mc-cat-05-erling-haaland.jpg', 'mc-cat-18-phil-foden.jpg', 'mc-cat-29-gianluigi-donnarumma.jpg', 'mc-exp-pl01-rayan-cherki.jpg', 'mc-exp-pl02-jeremy-doku.jpg', 'mc-exp-pl03-antoine-semenyo.jpg');
UPDATE mega_cards SET team = 'Manchester United' WHERE team = '' AND image IN ('mc-exp-s02-cristiano-ronaldo-red-legacy.jpg', 'mc-cat-22-bruno-fernandes.jpg', 'mc-exp-pl10-matheus-cunha.jpg', 'mc-exp-pl11-bryan-mbeumo.jpg', 'mc-exp-pl12-benjamin-sesko.jpg', 'mc-cat-45-david-beckham.jpg', 'mc-cat-46-wayne-rooney.jpg', 'mc-cat-57-rio-ferdinand.jpg', 'mc-cat-60-paul-scholes.jpg', 'mc-cat-67-eric-cantona.jpg');
UPDATE mega_cards SET team = 'Napoli' WHERE team = '' AND image IN ('mc-cat-23-kevin-de-bruyne.jpg', 'mc-cat-51-diego-maradona.jpg');
UPDATE mega_cards SET team = 'Newcastle United' WHERE team = '' AND image IN ('mc-exp-pl07-anthony-elanga.jpg', 'mc-exp-pl08-harvey-barnes.jpg', 'mc-exp-pl09-lewis-hall.jpg');
UPDATE mega_cards SET team = 'Nottingham Forest' WHERE team = '' AND image IN ('mc-exp-pl35-morgan-gibbs-white.jpg', 'mc-exp-pl36-chris-wood.jpg');
UPDATE mega_cards SET team = 'Paris Saint-Germain' WHERE team = '' AND image IN ('mc-cat-13-ousmane-dembele.jpg', 'mc-cat-27-achraf-hakimi.jpg', 'mc-cat-31-desire-doue.jpg', 'mc-cat-36-joao-neves.jpg', 'mc-cat-47-zlatan-ibrahimovic.jpg');
UPDATE mega_cards SET team = 'Real Madrid' WHERE team = '' AND image IN ('mc-exp-s01-cristiano-ronaldo-eclipse.jpg', 'mc-exp-s05-kylian-mbappe-galactic.jpg', 'mc-exp-s09-jude-bellingham-royal-aura.jpg', 'mc-cat-04-kylian-mbappe.jpg', 'mc-cat-06-jude-bellingham.jpg', 'mc-cat-09-vinicius-junior.jpg', 'mc-cat-28-thibaut-courtois.jpg', 'mc-cat-33-endrick.jpg', 'mc-cat-34-arda-guler.jpg', 'mc-cat-43-zinedine-zidane.jpg', 'mc-cat-48-gareth-bale.jpg', 'mc-cat-53-roberto-carlos.jpg', 'mc-cat-64-luis-figo.jpg', 'mc-cat-70-iker-casillas.jpg');
UPDATE mega_cards SET team = 'Santos' WHERE team = '' AND image IN ('mc-cat-12-neymar.jpg', 'mc-cat-50-pele.jpg');
UPDATE mega_cards SET team = 'Sunderland' WHERE team = '' AND image IN ('mc-exp-pl37-granit-xhaka.jpg', 'mc-exp-pl38-enzo-le-fee.jpg');
UPDATE mega_cards SET team = 'Tottenham Hotspur' WHERE team = '' AND image IN ('mc-exp-pl21-xavi-simons.jpg', 'mc-exp-pl22-mohammed-kudus.jpg');
UPDATE mega_cards SET team = 'Trabzonspor' WHERE team = '' AND image IN ('mc-cat-10-mohamed-salah.jpg');

-- Members only: the shop opens with this code (change it any time in Ops > Mega Cards > Settings).
INSERT IGNORE INTO mega_card_settings (setting_key, setting_value) VALUES ('access_code', 'MEGA-2176');
