<?php
/*
 * Player reports: the wording and lists from Matt's Player Report Builder v12 (player_report_system_v12.html), 26 Nov 2026.
 * Generated from the builder so the text matches it word for word. {n} is where the child's first name goes.
 * Written with 'they/their'; rp_pron() switches to he or she. PHP 7.4 compatible (used by Ops and the parent account).
 *
 * 26 Nov 2026: the Sep–Dec 2026 term topics (Matt: Passing, Shooting, First Touch (control), 1v1s (defending and attacking))
 * were added from tools/newtopics.json and are the default for new classes (RP_TOPICS_DEFAULT). The builder's own four
 * (Battling, Team Play, Take Ons, Finishing) stay available. After 'they', use only past-tense verbs, modals, 'they are'
 * or 'they do not', so the he/she switch reads correctly. tools/termly_fixes.json makes it read as a whole term, not one session.
 */

const RP_CRITERIA = [
    'Passing' => [
        [
            'id' => 'technique',
            'l' => 'Passing technique',
            'd' => 'Using the inside of the foot, with the standing foot beside the ball.',
        ],
        [
            'id' => 'accuracy',
            'l' => 'Accuracy',
            'd' => 'Finding a teammate\'s feet with the pass.',
        ],
        [
            'id' => 'weight',
            'l' => 'Weight of pass',
            'd' => 'Firm enough to arrive, soft enough to control.',
        ],
        [
            'id' => 'vision',
            'l' => 'Seeing the pass',
            'd' => 'Looking up and choosing the right pass at the right time.',
        ],
    ],
    'Shooting' => [
        [
            'id' => 'technique',
            'l' => 'Striking technique',
            'd' => 'Clean contact through the laces, body over the ball.',
        ],
        [
            'id' => 'accuracy',
            'l' => 'Accuracy',
            'd' => 'Hitting the target and aiming for the corners.',
        ],
        [
            'id' => 'power',
            'l' => 'Power',
            'd' => 'Striking the ball firmly when the chance is on.',
        ],
        [
            'id' => 'composure',
            'l' => 'Composure',
            'd' => 'Staying calm and making the right choice in front of goal.',
        ],
    ],
    'First Touch' => [
        [
            'id' => 'cushion',
            'l' => 'Cushioning the ball',
            'd' => 'Taking the pace off the ball so it stays close.',
        ],
        [
            'id' => 'space',
            'l' => 'Touch into space',
            'd' => 'A first touch away from pressure and into space.',
        ],
        [
            'id' => 'surfaces',
            'l' => 'Using different surfaces',
            'd' => 'Controlling with the inside, outside, sole, thigh and chest.',
        ],
        [
            'id' => 'awareness',
            'l' => 'Awareness',
            'd' => 'Checking the space before the ball arrives.',
        ],
    ],
    '1v1s' => [
        [
            'id' => 'attack',
            'l' => 'Taking players on',
            'd' => 'Confidence to run at a defender with the ball.',
        ],
        [
            'id' => 'beat',
            'l' => 'Beating a defender',
            'd' => 'Using skills, a change of direction and a burst of speed to get past.',
        ],
        [
            'id' => 'stance',
            'l' => 'Defending stance',
            'd' => 'Getting close, low and side-on, and staying on their feet.',
        ],
        [
            'id' => 'winball',
            'l' => 'Winning the ball',
            'd' => 'Being patient and picking the right moment to win it back.',
        ],
    ],
    'Battling' => [
        [
            'id' => 'bravery',
            'l' => 'Bravery',
            'd' => 'Willingness to go into challenges and compete physically.',
        ],
        [
            'id' => 'bodypos',
            'l' => 'Body position',
            'd' => 'Getting close, low and balanced when challenging.',
        ],
        [
            'id' => 'timing',
            'l' => 'Timing',
            'd' => 'Picking the right moment rather than diving in.',
        ],
        [
            'id' => 'reaction',
            'l' => 'Reactions',
            'd' => 'Responding quickly after winning or losing the ball.',
        ],
    ],
    'Team Play' => [
        [
            'id' => 'passing',
            'l' => 'Passing quality',
            'd' => 'Accuracy, weight and timing of passes.',
        ],
        [
            'id' => 'movement',
            'l' => 'Movement off the ball',
            'd' => 'Creating options and support runs.',
        ],
        [
            'id' => 'communication',
            'l' => 'Communication',
            'd' => 'Talking, calling and organising teammates.',
        ],
        [
            'id' => 'decision',
            'l' => 'Decision-making',
            'd' => 'Choosing when to pass, hold or move on.',
        ],
    ],
    'Take Ons' => [
        [
            'id' => 'confidence',
            'l' => '1v1 confidence',
            'd' => 'Willingness to take on defenders.',
        ],
        [
            'id' => 'technique',
            'l' => 'Dribbling technique',
            'd' => 'Close control and use of both feet.',
        ],
        [
            'id' => 'speed',
            'l' => 'Change of speed',
            'd' => 'Accelerating past or slowing to unbalance defenders.',
        ],
        [
            'id' => 'creativity',
            'l' => 'Creativity',
            'd' => 'Trying different skills and moves.',
        ],
    ],
    'Finishing' => [
        [
            'id' => 'technique2',
            'l' => 'Shooting technique',
            'd' => 'Clean contact, body shape and follow-through.',
        ],
        [
            'id' => 'accuracy',
            'l' => 'Accuracy',
            'd' => 'Hitting the target and placing shots well.',
        ],
        [
            'id' => 'composure',
            'l' => 'Composure',
            'd' => 'Staying calm in front of goal under pressure.',
        ],
        [
            'id' => 'selection',
            'l' => 'Shot selection',
            'd' => 'Choosing the right moment and type of shot.',
        ],
    ],
];

const RP_SCORE_FEEDBACK = [
    'Passing' => [
        'technique' => [
            'hi' => '{n}\'s passing technique was excellent this term — a clean contact with the inside of the foot and the standing foot planted in the right place.',
            'mid' => '{n}\'s passing technique is coming along well, with more clean, controlled contacts each week.',
            'lo' => 'We are working with {n} on the basics of passing technique — using the inside of the foot and planting the standing foot beside the ball.',
        ],
        'accuracy' => [
            'hi' => '{n}\'s passes were really accurate — time after time they found a teammate\'s feet.',
            'mid' => '{n} is becoming more accurate with their passing and is finding teammates more often.',
            'lo' => 'Accuracy is a key focus for {n} — taking an extra moment to aim the pass at a teammate\'s feet will make a big difference.',
        ],
        'weight' => [
            'hi' => 'The weight of {n}\'s passes was spot on — firm enough to arrive quickly, soft enough for a teammate to control.',
            'mid' => '{n} is getting a better feel for the weight of a pass, though some still run away from teammates or arrive short.',
            'lo' => 'Getting the weight of the pass right is a great next step for {n}, so teammates can control the ball easily.',
        ],
        'vision' => [
            'hi' => '{n} consistently looked up before passing and picked out brilliant options — a real sign of a player who reads the game.',
            'mid' => '{n} is starting to look up more before passing and is choosing better options.',
            'lo' => 'Lifting the head to see the options before passing is something we will keep encouraging with {n}.',
        ],
    ],
    'Shooting' => [
        'technique' => [
            'hi' => '{n}\'s striking technique was excellent — clean contact through the laces with their body over the ball.',
            'mid' => '{n}\'s striking technique is improving, with more clean contacts as the term went on.',
            'lo' => '{n} is working on their striking technique — keeping the body over the ball and striking through the laces.',
        ],
        'accuracy' => [
            'hi' => '{n} hit the target time and again and was brilliant at picking out the corners.',
            'mid' => '{n} is getting more shots on target and is starting to aim for the corners.',
            'lo' => 'Accuracy before power is our message to {n} — hitting the target first will lead to more goals.',
        ],
        'power' => [
            'hi' => '{n} regularly struck the ball with real power, giving goalkeepers very little chance.',
            'mid' => '{n} is adding more power to their shots, especially when the ball is set up well.',
            'lo' => 'Building more power into their shots is something we will keep working on with {n}.',
        ],
        'composure' => [
            'hi' => '{n} was calm and composed in front of goal, picking the right option time after time.',
            'mid' => '{n} is becoming more composed in front of goal, though sometimes they rushed the chance.',
            'lo' => 'Staying calm and taking an extra moment in front of goal is a great next step for {n}.',
        ],
    ],
    'First Touch' => [
        'cushion' => [
            'hi' => '{n}\'s first touch was superb — cushioning the ball and keeping it close, even when it arrived quickly.',
            'mid' => '{n}\'s first touch is getting softer, and the ball is staying closer more often.',
            'lo' => 'Cushioning the ball so it stays close is a key focus for {n} going forward.',
        ],
        'space' => [
            'hi' => '{n} was brilliant at taking their first touch into space, away from pressure and ready to play.',
            'mid' => '{n} is starting to take their first touch into space rather than stopping the ball dead.',
            'lo' => 'Taking the first touch into space, away from defenders, is a great next step for {n}.',
        ],
        'surfaces' => [
            'hi' => '{n} consistently controlled the ball with different parts of the body — inside, outside, sole, thigh and chest.',
            'mid' => '{n} is growing in confidence controlling the ball with different surfaces, not just the inside of the foot.',
            'lo' => 'We are helping {n} get comfortable controlling the ball with different surfaces, like the sole, thigh and chest.',
        ],
        'awareness' => [
            'hi' => '{n} regularly checked over their shoulder before the ball arrived, so they always knew what to do next.',
            'mid' => '{n} is starting to look around before receiving, which is helping their first touch.',
            'lo' => 'Having a quick look before the ball arrives is something we will keep encouraging with {n}.',
        ],
    ],
    '1v1s' => [
        'attack' => [
            'hi' => '{n} was brilliant at running at defenders this term, showing real confidence with the ball.',
            'mid' => '{n} is growing in confidence to take players on and is trying it more often.',
            'lo' => 'Having the confidence to run at a defender is something we will keep encouraging with {n}.',
        ],
        'beat' => [
            'hi' => '{n} regularly beat defenders with clever skills and a sharp burst of speed — a real threat in 1v1s.',
            'mid' => '{n} is starting to beat defenders more often, using skills and changes of direction.',
            'lo' => 'Using a skill and a change of speed to get past defenders is a great next step for {n}.',
        ],
        'stance' => [
            'hi' => '{n}\'s defending stance was excellent — close, low and side-on, and always staying on their feet.',
            'mid' => '{n} is improving their defending stance, getting closer and lower to the attacker.',
            'lo' => 'Getting close, low and side-on when defending is a key focus for {n} going forward.',
        ],
        'winball' => [
            'hi' => '{n} was patient and picked the right moment to win the ball back again and again.',
            'mid' => '{n} is winning the ball back more often, though sometimes they dived in a little early.',
            'lo' => 'Staying patient and waiting for the right moment to win the ball is a great next step for {n}.',
        ],
    ],
    'Battling' => [
        'bravery' => [
            'hi' => '{n} really threw themselves into challenges this term and showed no fear in 1v1 duels.',
            'mid' => '{n} is developing confidence in challenges and is beginning to compete more consistently.',
            'lo' => '{n} is still finding their feet in 1v1 situations — bravery is something we will keep encouraging.',
        ],
        'bodypos' => [
            'hi' => '{n}\'s body position when closing down was excellent — low, balanced and well-positioned.',
            'mid' => '{n} is improving their body shape when engaging opponents, with some solid moments this term.',
            'lo' => 'Getting low and balanced before challenges is a key area for {n} to focus on going forward.',
        ],
        'timing' => [
            'hi' => 'The timing of {n}\'s challenges was impressive — patient, composed and well-judged.',
            'mid' => '{n} is improving their challenge timing, though there are still moments where they could wait a fraction longer.',
            'lo' => '{n} will benefit from working on the timing of their challenges — staying patient before committing.',
        ],
        'reaction' => [
            'hi' => '{n}\'s reactions after losing the ball were brilliant — immediately working to win it back.',
            'mid' => '{n} is starting to react better after losing possession, which is a real positive step.',
            'lo' => 'Reacting quicker after losing the ball is a great next step for {n}.',
        ],
    ],
    'Team Play' => [
        'passing' => [
            'hi' => '{n}\'s passing was a real highlight — accurate, well-weighted and always picking the right option.',
            'mid' => '{n} showed some good passing moments and is building confidence when moving the ball.',
            'lo' => '{n} is developing their passing game — accuracy and weight of pass are areas we are working on together.',
        ],
        'movement' => [
            'hi' => '{n}\'s movement off the ball was superb — always finding space and making themselves available.',
            'mid' => '{n} is improving their movement, making some good support runs and starting to find pockets of space.',
            'lo' => 'Moving into space when the team has the ball is a key development area we are focusing on with {n}.',
        ],
        'communication' => [
            'hi' => '{n} was a real leader on the pitch this term, communicating brilliantly and organising teammates.',
            'mid' => '{n} is starting to communicate more on the pitch, which is making a real difference to their game.',
            'lo' => 'We are encouraging {n} to talk more during sessions — communication is a skill that will really lift their game.',
        ],
        'decision' => [
            'hi' => '{n}\'s decision-making was excellent — always knowing when to pass, hold or move the ball on quickly.',
            'mid' => '{n} is making better decisions with the ball and showing improved awareness of their options.',
            'lo' => 'Improving decision-making speed is a key focus for {n} — knowing their next move before the ball arrives.',
        ],
    ],
    'Take Ons' => [
        'confidence' => [
            'hi' => '{n} was fearless in 1v1 situations this term — always wanting to take on their opponent.',
            'mid' => '{n} is building confidence in 1v1 situations and is starting to back themselves more in these moments.',
            'lo' => 'We are working on building {n}\'s confidence to take on defenders — every attempt is a step forward.',
        ],
        'technique' => [
            'hi' => '{n}\'s dribbling technique was excellent — close control, both feet used well and great touch.',
            'mid' => '{n}\'s close control is improving and they are beginning to use both feet more comfortably.',
            'lo' => 'Close control and touch are areas we are developing with {n} through regular ball work.',
        ],
        'speed' => [
            'hi' => '{n} used changes of speed brilliantly — catching defenders off guard and creating space confidently.',
            'mid' => '{n} is starting to vary their pace when dribbling, which is beginning to cause defenders real problems.',
            'lo' => 'Learning to use changes of speed will be a real game-changer for {n} when taking on opponents.',
        ],
        'creativity' => [
            'hi' => '{n}\'s creativity with the ball was fantastic — always trying something different and keeping defenders guessing.',
            'mid' => '{n} showed some creative moments this term and is becoming more willing to express themselves on the ball.',
            'lo' => 'We are encouraging {n} to be more creative and try new skills — the more they experiment, the better they will become.',
        ],
    ],
    'Finishing' => [
        'technique2' => [
            'hi' => '{n}\'s shooting technique was impressive — clean contact, great body shape and a controlled strike.',
            'mid' => '{n} is improving their shooting technique, with cleaner contacts and better body shape developing nicely.',
            'lo' => 'We are focusing on {n}\'s shooting technique — a clean contact and strong follow-through are the foundations.',
        ],
        'accuracy' => [
            'hi' => '{n} was very accurate in front of goal this term — consistently hitting the target and making the goalkeeper work.',
            'mid' => '{n}\'s accuracy is improving and they are beginning to place the ball much more consistently on target.',
            'lo' => 'Improving accuracy is a key focus for {n} — we always say accuracy first, then power.',
        ],
        'composure' => [
            'hi' => '{n} showed brilliant composure in front of goal — calm, collected and executing their finish with quality.',
            'mid' => '{n} is developing their composure in front of goal and is starting to slow the moment down before shooting.',
            'lo' => 'Staying calm in front of goal is something we are working on with {n} — composure comes with repetition.',
        ],
        'selection' => [
            'hi' => '{n}\'s shot selection was excellent — always choosing the right moment and the right type of finish.',
            'mid' => '{n} is improving their shot selection, showing better awareness of when and how to shoot.',
            'lo' => 'Shot selection is an area we are developing with {n} — knowing when to shoot and when to set up a better chance.',
        ],
    ],
];

const RP_EFFORT_FEEDBACK = [
    'effort' => [
        'hi' => '{n}\'s effort levels were outstanding all term — they gave absolutely everything, week after week.',
        'mid' => '{n} worked hard all term and put in a solid shift in every session.',
        'lo' => 'We would love to see {n} push themselves a little harder in future sessions — effort is something everyone can control.',
    ],
    'attitude' => [
        'hi' => 'The attitude {n} brought to sessions was brilliant — positive, focused and a pleasure to coach.',
        'mid' => '{n} had a good attitude throughout and engaged well with the activities.',
        'lo' => 'We are working with {n} on their attitude in sessions — a positive mindset will really help them progress.',
    ],
    'resilience' => [
        'hi' => '{n}\'s resilience was a real standout quality — bouncing back from every setback with determination.',
        'mid' => '{n} showed good resilience this term and kept going even when things didn\'t go their way.',
        'lo' => 'Building resilience is a key focus for {n} — learning to bounce back quickly from mistakes is part of becoming a great player.',
    ],
];

const RP_OBS = [
    'Passing' => [
        'positive' => [
            [
                'label' => 'Takes pride in every pass',
                'text' => '{n} took real pride in every pass this term, always aiming for quality over speed.',
            ],
            [
                'label' => 'Uses both feet',
                'text' => '{n} was happy to pass with both feet, which made them much harder to close down.',
            ],
            [
                'label' => 'Pass and move',
                'text' => '{n} passed and moved brilliantly, always offering for the ball straight back.',
            ],
            [
                'label' => 'Great range of passing',
                'text' => '{n} showed a great range of passing — short, sharp passes and longer ones delivered with quality.',
            ],
            [
                'label' => 'Brilliant in passing games',
                'text' => '{n} stood out in our passing games, keeping the ball for the team under pressure.',
            ],
        ],
        'improve' => [
            [
                'label' => 'Plant the standing foot',
                'text' => 'We want {n} to plant their standing foot beside the ball before passing, for more control.',
            ],
            [
                'label' => 'Look up before passing',
                'text' => '{n} will benefit from looking up before the ball arrives, so they already know where the pass is going.',
            ],
            [
                'label' => 'Use the weaker foot',
                'text' => 'Passing with the weaker foot more often is a great next step for {n}.',
            ],
            [
                'label' => 'Move after passing',
                'text' => 'We want {n} to move straight after passing, so they are ready for the next ball.',
            ],
        ],
    ],
    'Shooting' => [
        'positive' => [
            [
                'label' => 'Clinical finishing',
                'text' => '{n} was clinical in front of goal this term and scored some brilliant goals.',
            ],
            [
                'label' => 'Shoots with both feet',
                'text' => '{n} was confident shooting with both feet, which made them a real danger.',
            ],
            [
                'label' => 'Always looking to shoot',
                'text' => '{n} was always looking for a chance to shoot, showing great confidence.',
            ],
            [
                'label' => 'Great placement',
                'text' => '{n}\'s placement was excellent — passing the ball into the corners rather than just hitting it hard.',
            ],
            [
                'label' => 'Brave in the box',
                'text' => '{n} was brave in and around the box, getting on the end of chances.',
            ],
        ],
        'improve' => [
            [
                'label' => 'Accuracy before power',
                'text' => 'We want {n} to focus on accuracy first, then add power once the technique is there.',
            ],
            [
                'label' => 'Body over the ball',
                'text' => '{n} will benefit from keeping their head steady and body over the ball when striking.',
            ],
            [
                'label' => 'Shoot with the weaker foot',
                'text' => 'Shooting with the weaker foot more often is a great next step for {n}.',
            ],
            [
                'label' => 'Shoot earlier',
                'text' => 'We want {n} to shoot earlier when the chance appears, rather than taking one touch too many.',
            ],
        ],
    ],
    'First Touch' => [
        'positive' => [
            [
                'label' => 'Soft first touch',
                'text' => '{n} had a lovely soft first touch this term, killing the ball dead when needed.',
            ],
            [
                'label' => 'Controls, then creates',
                'text' => '{n} regularly controlled the ball and created something straight away — exactly what we look for.',
            ],
            [
                'label' => 'Calm under pressure',
                'text' => '{n} stayed calm under pressure and controlled the ball cleanly with defenders close by.',
            ],
            [
                'label' => 'Uses both feet',
                'text' => '{n} was confident controlling the ball with both feet.',
            ],
            [
                'label' => 'Great control in the air',
                'text' => '{n} showed great control of balls in the air, using the thigh and chest well.',
            ],
        ],
        'improve' => [
            [
                'label' => 'Soften the touch',
                'text' => 'We want {n} to relax the foot as the ball arrives, so it does not bounce away.',
            ],
            [
                'label' => 'Look before receiving',
                'text' => '{n} will benefit from looking around before the ball arrives, to know where the space is.',
            ],
            [
                'label' => 'Touch out of the feet',
                'text' => 'Taking the first touch out of their feet and into space is a great next step for {n}.',
            ],
            [
                'label' => 'Open body to receive',
                'text' => 'We want {n} to open their body up when receiving, so they can see more of the pitch.',
            ],
        ],
    ],
    '1v1s' => [
        'positive' => [
            [
                'label' => 'Fearless going forward',
                'text' => '{n} was fearless in 1v1s, always willing to take a defender on.',
            ],
            [
                'label' => 'Great skills',
                'text' => '{n} used some great skills to get past defenders this term.',
            ],
            [
                'label' => 'Explosive change of speed',
                'text' => '{n} showed an explosive change of speed after beating a defender.',
            ],
            [
                'label' => 'Tough to beat',
                'text' => '{n} was really tough to beat as a defender — patient, close and strong.',
            ],
            [
                'label' => 'Wins the ball back',
                'text' => '{n} won the ball back brilliantly and quickly turned defence into attack.',
            ],
        ],
        'improve' => [
            [
                'label' => 'Attack at speed',
                'text' => 'We want {n} to run at defenders with more speed and purpose.',
            ],
            [
                'label' => 'Burst away after the skill',
                'text' => '{n} will benefit from bursting away quickly after using a skill.',
            ],
            [
                'label' => 'Stay on feet',
                'text' => 'Staying on their feet longer, rather than diving in, is a great next step for {n} when defending.',
            ],
            [
                'label' => 'Side-on and low',
                'text' => 'We want {n} to get side-on and low when defending, to show the attacker one way.',
            ],
        ],
    ],
    'Battling' => [
        'positive' => [
            [
                'label' => 'Won most 1v1 duels',
                'text' => '{n} won the majority of their 1v1 challenges this term, which was a real highlight.',
            ],
            [
                'label' => 'Great body shape',
                'text' => '{n}\'s body shape in challenges was excellent — low, strong and well-balanced.',
            ],
            [
                'label' => 'Excellent reactions',
                'text' => '{n} showed fantastic reactions throughout, winning second balls and recovering quickly.',
            ],
            [
                'label' => 'Never gave up',
                'text' => '{n} showed brilliant determination this term — never giving up on a challenge or a lost cause.',
            ],
            [
                'label' => 'Dominated in training',
                'text' => '{n} stood out in every battling drill, competing hard and consistently coming out on top.',
            ],
        ],
        'improve' => [
            [
                'label' => 'Get closer before challenging',
                'text' => 'We want {n} to get closer to their opponent before committing to a challenge.',
            ],
            [
                'label' => 'Stay on feet longer',
                'text' => '{n} will benefit from staying on their feet a little longer before going to ground.',
            ],
            [
                'label' => 'Improve reaction time',
                'text' => 'Working on reaction speed after winning or losing the ball is a great next step for {n}.',
            ],
            [
                'label' => 'Stronger body position',
                'text' => 'Building a stronger, lower body position when challenging is a key focus for {n} going forward.',
            ],
        ],
    ],
    'Team Play' => [
        'positive' => [
            [
                'label' => 'Excellent support play',
                'text' => '{n} made brilliant support runs throughout, always offering an option to teammates.',
            ],
            [
                'label' => 'Great passing range',
                'text' => '{n}\'s range of passing was impressive — both short and longer passes delivered with quality.',
            ],
            [
                'label' => 'Strong communicator',
                'text' => '{n} was vocal and encouraging throughout, helping to organise and motivate the team.',
            ],
            [
                'label' => 'Smart decision-making',
                'text' => '{n} made consistently smart decisions this term — knowing when to play quickly and when to hold.',
            ],
            [
                'label' => 'Always available',
                'text' => '{n} was always available for teammates, constantly working to get into good positions.',
            ],
        ],
        'improve' => [
            [
                'label' => 'Move more off the ball',
                'text' => 'We want {n} to keep moving when they do not have the ball — good positioning starts off the ball.',
            ],
            [
                'label' => 'Communicate more',
                'text' => '{n} can make a big difference by talking more on the pitch — calling for the ball and directing teammates.',
            ],
            [
                'label' => 'Speed up passing decisions',
                'text' => '{n} will benefit from making passing decisions a little quicker — the ball always moves faster than the player.',
            ],
            [
                'label' => 'Look up before receiving',
                'text' => 'We are encouraging {n} to scan the pitch before receiving the ball so they already know their next pass.',
            ],
        ],
    ],
    'Take Ons' => [
        'positive' => [
            [
                'label' => 'Fearless in 1v1s',
                'text' => '{n} was fearless this term — taking on defenders with confidence and real intent.',
            ],
            [
                'label' => 'Excellent skill moves',
                'text' => '{n} pulled off some excellent skill moves, leaving defenders off-balance and creating real chances.',
            ],
            [
                'label' => 'Used both feet well',
                'text' => '{n} used both feet effectively when dribbling — a brilliant technical quality at their age.',
            ],
            [
                'label' => 'Great pace changes',
                'text' => '{n} used changes of pace brilliantly, catching defenders by surprise and creating space with cleverness.',
            ],
            [
                'label' => 'Creative and expressive',
                'text' => '{n} was wonderfully expressive on the ball — always trying something new and keeping everyone guessing.',
            ],
        ],
        'improve' => [
            [
                'label' => 'Head up when dribbling',
                'text' => 'We want {n} to keep their head up more when dribbling to spot opportunities earlier.',
            ],
            [
                'label' => 'Use weaker foot more',
                'text' => 'Developing the weaker foot is a key focus for {n} — it will make them far harder to defend against.',
            ],
            [
                'label' => 'Braver in tight areas',
                'text' => '{n} can be even more effective by being braver in tight areas — backing themselves to take on opponents.',
            ],
            [
                'label' => 'Add more variation',
                'text' => 'Adding more variation to their take-on moves will make {n} even harder to read for defenders.',
            ],
        ],
    ],
    'Finishing' => [
        'positive' => [
            [
                'label' => 'Excellent shooting technique',
                'text' => '{n}\'s shooting technique was superb — clean contact, great shape and controlled power.',
            ],
            [
                'label' => 'Great accuracy',
                'text' => '{n} was very accurate in front of goal, consistently finding the corners and making the keeper work.',
            ],
            [
                'label' => 'Composed in front of goal',
                'text' => '{n} showed real composure when finishing — calm, focused and clinical when the chance arrived.',
            ],
            [
                'label' => 'Followed in for rebounds',
                'text' => '{n} did brilliantly to follow in on rebounds, showing great awareness and a real striker\'s instinct.',
            ],
            [
                'label' => 'Excellent shot selection',
                'text' => '{n}\'s shot selection was excellent — always picking the right moment and the right finish.',
            ],
        ],
        'improve' => [
            [
                'label' => 'Shoot more often',
                'text' => 'We want {n} to back themselves and shoot more — if the opportunity is there, take it.',
            ],
            [
                'label' => 'Weak foot finishing',
                'text' => 'Finishing with the weaker foot is an important next step for {n} — it will make them a more complete finisher.',
            ],
            [
                'label' => 'Follow in on rebounds',
                'text' => 'We want {n} to follow in every shot — the rebound is often the easiest chance to score.',
            ],
            [
                'label' => 'Shoot earlier',
                'text' => '{n} will benefit from shooting a little earlier — sometimes the first chance is the best chance.',
            ],
        ],
    ],
];

const RP_CHALLENGES = [
    'Passing' => [
        1 => 'Pass against a wall 20 times with each foot — inside of the foot, standing foot beside the ball, {n}!',
        2 => 'Set up two targets a few steps apart and pass between them. How many in a row can you hit?',
        3 => 'Pass with a family member using only your weaker foot. Can you get to 20 without a mistake?',
    ],
    'Shooting' => [
        1 => 'Shoot at a target 15 times with each foot — accuracy before power, {n}!',
        2 => 'Pick a corner before every shot. Out of 10 shots, how many go where you aimed?',
        3 => 'Strike 10 shots against a wall through the laces, keeping your body over the ball.',
    ],
    'First Touch' => [
        1 => 'Throw a ball against a wall and control it with a different surface each time — inside, outside, sole, thigh, chest.',
        2 => 'Ask a family member to throw or pass the ball to you. Control it in one touch, then pass it back. Try 20.',
        3 => 'Kick the ball up high, then control it dead with one touch. How many out of 10 can you do, {n}?',
    ],
    '1v1s' => [
        1 => 'Dribble at a cone, use a skill, then burst away. 10 times each side, {n}!',
        2 => 'Play 1v1 against a family member — try to dribble past them, then swap and defend. First to 5 wins!',
        3 => 'Practise your defending stance: side-on, knees bent, on your toes. Shuffle side to side for 30 seconds, 5 times.',
    ],
    'Battling' => [
        1 => 'Practise 10 quick side-steps and 10 sprint starts — build those reactions, {n}!',
        2 => 'Run at a target, stop sharply and change direction. Repeat 10 times.',
        3 => 'Watch a match and count every brave 1v1 challenge — notice body shape and determination.',
    ],
    'Team Play' => [
        1 => 'Passing against a wall 20 times with each foot — focus on accuracy and a clean touch.',
        2 => 'Ask a family member to move while you find them with passes. Try 15 each.',
        3 => 'Watch football and count successful combinations — think about the movement involved.',
    ],
    'Take Ons' => [
        1 => 'Practise 10 stepovers, 10 drag backs and 10 direction changes — both feet, {n}!',
        2 => 'Dribble between two cones with quick direction changes. 10 sets each foot.',
        3 => 'Take on a cone defender — approach at pace, use a skill, accelerate away. 10 times each side.',
    ],
    'Finishing' => [
        1 => 'Shoot at a target 15 times with each foot — accuracy before power.',
        2 => '10 first-time shots against a wall — focus on timing and clean contact.',
        3 => '5 shots from 5 positions. Record your score out of 25 and try to beat it.',
    ],
];

const RP_TOPICS = [
    'Passing',
    'Shooting',
    'First Touch',
    '1v1s',
    'Battling',
    'Team Play',
    'Take Ons',
    'Finishing',
];

const RP_TOPICS_DEFAULT = [
    'Passing',
    'Shooting',
    'First Touch',
    '1v1s',
];

const RP_ICON = [
    'Passing' => '🎯',
    'Shooting' => '🥅',
    'First Touch' => '🧲',
    '1v1s' => '⚡',
    'Battling' => '⚔️',
    'Team Play' => '🤝',
    'Take Ons' => '🏃',
    'Finishing' => '⚽',
];

const RP_EFFORT = [
    [
        'k' => 'effort',
        'l' => 'Effort',
        'd' => 'How hard they work',
    ],
    [
        'k' => 'attitude',
        'l' => 'Attitude',
        'd' => 'Listening, positivity',
    ],
    [
        'k' => 'resilience',
        'l' => 'Resilience',
        'd' => 'Bouncing back',
    ],
];

const RP_POSITIONS = [
    'Goalkeeper',
    'Defender',
    'Centre-back',
    'Full-back',
    'Midfielder',
    'Attacking midfielder',
    'Winger',
    'Striker',
    'No preference yet',
];

const RP_STRENGTHS = [
    'Bravery and determination',
    'Close control and dribbling',
    'Passing and vision',
    'Work rate and effort',
    'Composure on the ball',
    'Communication and leadership',
    'Finishing and goal-scoring',
    'Attitude and coachability',
    'Physical strength and presence',
    'Speed and acceleration',
    'Resilience and bounce-back',
    'Creativity and flair',
];

const RP_GOALS = [
    'Improve weaker foot' => 'improve their weaker foot',
    'Shoot more often' => 'shoot more often',
    'Communicate more on the pitch' => 'communicate more on the pitch',
    'Be braver in 1v1 situations' => 'be braver in 1v1 situations',
    'Improve passing accuracy' => 'improve their passing accuracy',
    'Work harder off the ball' => 'work harder off the ball',
    'Stay composed under pressure' => 'stay composed under pressure',
    'Improve body position in challenges' => 'improve their body position in challenges',
    'Make better decisions with the ball' => 'make better decisions with the ball',
    'Be more consistent each week' => 'be more consistent each week',
    'Improve first touch' => 'improve their first touch',
    'Follow in for rebounds' => 'follow in for rebounds',
];

const RP_BANDS = [
    [
        'max' => 3,
        'l' => 'Developing',
        'c' => '#b91c1c',
        'bg' => '#fef2f2',
        'bd' => '#fecaca',
        'bar' => '#dc2626',
    ],
    [
        'max' => 5,
        'l' => 'Working on it',
        'c' => '#c2410c',
        'bg' => '#fff7ed',
        'bd' => '#fed7aa',
        'bar' => '#f97316',
    ],
    [
        'max' => 7,
        'l' => 'Good',
        'c' => '#a16207',
        'bg' => '#fefce8',
        'bd' => '#fde68a',
        'bar' => '#eab308',
    ],
    [
        'max' => 10,
        'l' => 'Excellent',
        'c' => '#15803d',
        'bg' => '#f0fdf4',
        'bd' => '#bbf7d0',
        'bar' => '#16a34a',
    ],
];
