<?php
/*
 * Player reports: wording for young children (6 and under), written to be read aloud to the child by a parent.
 * Matt, 26 Nov 2026: "I need it to sound and feel like a parent is going to read it to a 5-6 year old". It talks to the child as
 * "you" (his choice), so there is no he/she switching: {n} is the child's first name. Same order as content.php, so the
 * picks and challenges line up. Built from tools/young.json by tools/make_young.php. PHP 7.4 compatible.
 */

const RP_YOUNG_AGE = 6;

const RP_YOUNG_EFFORT = [
    'effort' => [
        'hi' => 'Every single week, you\'ve tried your very hardest.',
        'mid' => 'You\'ve worked hard in your sessions this term.',
        'lo' => 'Next term, let\'s try our very hardest in every game, because we know you can.',
    ],
    'attitude' => [
        'hi' => 'You\'ve been happy, kind and ready to learn every time you\'ve come to football.',
        'mid' => 'You\'ve listened well and joined in with the games.',
        'lo' => 'Listening to your coaches and joining in with every game will help you get even better.',
    ],
    'resilience' => [
        'hi' => 'Whenever things have gone wrong, you\'ve got straight back up and tried again.',
        'mid' => 'You\'ve kept trying, even when things have been tricky.',
        'lo' => 'Everyone makes mistakes, even the best footballers, so the trick is to keep on trying.',
    ],
];

const RP_YOUNG_STRENGTHS = [
    'Bravery and determination' => 'being brave and never giving up',
    'Close control and dribbling' => 'dribbling and keeping the ball close',
    'Passing and vision' => 'passing to your friends',
    'Work rate and effort' => 'working really hard',
    'Composure on the ball' => 'staying calm with the ball',
    'Communication and leadership' => 'talking to your team and helping your friends',
    'Finishing and goal-scoring' => 'scoring goals',
    'Attitude and coachability' => 'listening and trying new things',
    'Physical strength and presence' => 'being strong on the ball',
    'Speed and acceleration' => 'running super fast',
    'Resilience and bounce-back' => 'bouncing back when things go wrong',
    'Creativity and flair' => 'trying clever tricks',
];

const RP_YOUNG_GOALS = [
    'Improve weaker foot' => 'use your other foot more',
    'Shoot more often' => 'have more shots at goal',
    'Communicate more on the pitch' => 'talk to your team more',
    'Be braver in 1v1 situations' => 'be even braver when it\'s 1 against 1',
    'Improve passing accuracy' => 'get your passes right to your friend\'s feet',
    'Work harder off the ball' => 'keep running to help your team, even when you don\'t have the ball',
    'Stay composed under pressure' => 'stay calm when someone is trying to take the ball',
    'Improve body position in challenges' => 'stay low and strong when you go for the ball',
    'Make better decisions with the ball' => 'look up and choose where to go with the ball',
    'Be more consistent each week' => 'try your very best every week',
    'Improve first touch' => 'keep the ball close when it comes to you',
    'Follow in for rebounds' => 'chase after your shots in case the ball bounces back',
];

const RP_YOUNG_SCORE_FEEDBACK = [
    'Passing' => [
        'technique' => [
            'hi' => 'You\'ve learned to pass with the side of your foot, and now you do it brilliantly.',
            'mid' => 'Passing with the side of your foot is getting better and better each week.',
            'lo' => 'We\'ll keep practising passing with the side of your foot, like giving the ball a gentle push.',
        ],
        'accuracy' => [
            'hi' => 'Week after week, your passes have gone straight to your friends\' feet.',
            'mid' => 'More and more of your passes are reaching your friends.',
            'lo' => 'Looking at your friend\'s feet before you pass will help the ball get to them.',
        ],
        'weight' => [
            'hi' => 'You know just how hard to pass, so your friends can stop the ball easily.',
            'mid' => 'You\'re learning how hard to kick the ball so your friends can stop it.',
            'lo' => 'Gentle passes are easier for your friends to stop, so let\'s keep practising those.',
        ],
        'vision' => [
            'hi' => 'You always look up to find a friend before you pass, just like the best players do.',
            'mid' => 'You\'re starting to look up for a friend before you pass.',
            'lo' => 'Remember to lift your head and look for a friend before you pass.',
        ],
    ],
    'Shooting' => [
        'technique' => [
            'hi' => 'You\'ve got really good at kicking the ball with your laces when you shoot.',
            'mid' => 'Kicking with your laces is getting better every week.',
            'lo' => 'We\'ll keep practising kicking with your laces, with your toes pointing down.',
        ],
        'accuracy' => [
            'hi' => 'Most of your shots go right where you aim them.',
            'mid' => 'More and more of your shots are going towards the goal.',
            'lo' => 'Looking at the goal before you shoot will help the ball go where you want.',
        ],
        'power' => [
            'hi' => 'Your shots have got so powerful that goalkeepers find them really hard to stop.',
            'mid' => 'Your shots are getting stronger and stronger.',
            'lo' => 'We\'ll keep helping you kick the ball harder when you shoot.',
        ],
        'composure' => [
            'hi' => 'Near the goal, you stay calm and pick your spot like a real striker.',
            'mid' => 'You\'re getting calmer when you shoot, even if you still rush a little sometimes.',
            'lo' => 'Near the goal, take a big breath and pick your spot, because there\'s no rush.',
        ],
    ],
    'First Touch' => [
        'cushion' => [
            'hi' => 'When the ball comes to you, you stop it softly, as if it landed on a pillow.',
            'mid' => 'You\'re getting better at stopping the ball softly.',
            'lo' => 'We\'ll keep practising stopping the ball softly, as if it were an egg.',
        ],
        'space' => [
            'hi' => 'Your first touch moves the ball into space, so you\'re always ready to play.',
            'mid' => 'You\'re starting to push the ball into space with your first touch.',
            'lo' => 'Next term, we\'ll practise pushing the ball into a space with your first touch.',
        ],
        'surfaces' => [
            'hi' => 'You can stop the ball with your feet, your thigh and even your chest.',
            'mid' => 'You\'ve been trying to stop the ball with different parts of your body.',
            'lo' => 'Let\'s try stopping the ball with the bottom of your foot and your thigh too.',
        ],
        'awareness' => [
            'hi' => 'You look around before the ball comes, so you always know what to do next.',
            'mid' => 'You\'re starting to look around before the ball comes to you.',
            'lo' => 'Have a quick look around before the ball comes, like a superhero on the lookout.',
        ],
    ],
    '1v1s' => [
        'attack' => [
            'hi' => 'You\'re so brave when you run at defenders with the ball.',
            'mid' => 'You\'ve been getting braver at running at defenders.',
            'lo' => 'Be brave and have a go at running at the defender with the ball.',
        ],
        'beat' => [
            'hi' => 'Your tricks and quick feet get you past defenders again and again.',
            'mid' => 'You\'re starting to get past defenders with your tricks.',
            'lo' => 'We\'ll practise doing a trick and then running away really fast.',
        ],
        'stance' => [
            'hi' => 'When you defend, you stay close, low and on your feet, so you\'re really hard to get past.',
            'mid' => 'You\'re getting better at staying close and low when you defend.',
            'lo' => 'When you defend, get close, bend your knees and stay on your feet.',
        ],
        'winball' => [
            'hi' => 'You wait for the right moment and then win the ball back, and you\'ve done it so many times.',
            'mid' => 'You\'ve been winning the ball back more often, but try not to dive in too quickly.',
            'lo' => 'Wait for the right moment before you win the ball, as patient as a cat.',
        ],
    ],
    'Battling' => [
        'bravery' => [
            'hi' => 'You\'re so brave, and you go for every ball.',
            'mid' => 'You\'ve been getting braver and going for the ball more.',
            'lo' => 'Be brave and go for the ball, because your coaches know you can do it.',
        ],
        'bodypos' => [
            'hi' => 'You stay low and strong whenever you go for the ball.',
            'mid' => 'You\'re getting better at staying low and strong.',
            'lo' => 'Bend your knees and stay strong when you go for the ball.',
        ],
        'timing' => [
            'hi' => 'You\'ve learned to wait for just the right moment to win the ball.',
            'mid' => 'You\'re learning to wait for the right moment to win the ball.',
            'lo' => 'Wait for the right moment before you go for the ball, because there\'s no rush.',
        ],
        'reaction' => [
            'hi' => 'If you lose the ball, you chase straight after it every time.',
            'mid' => 'You\'re getting quicker at chasing the ball back.',
            'lo' => 'If you lose the ball, chase straight after it, as quick as a cheetah.',
        ],
    ],
    'Team Play' => [
        'passing' => [
            'hi' => 'All term, your passes have been finding your friends.',
            'mid' => 'You\'re getting better at passing to your friends.',
            'lo' => 'Let\'s keep practising passing to your friends.',
        ],
        'movement' => [
            'hi' => 'You always run into space so your friends can pass to you.',
            'mid' => 'You\'re starting to run into space to help your team.',
            'lo' => 'When your team has the ball, run into a space so your friends can pass to you.',
        ],
        'communication' => [
            'hi' => 'You talk to your friends and help your team, just like a real captain.',
            'mid' => 'You\'ve started talking to your friends more on the pitch.',
            'lo' => 'Shout your friend\'s name when you want the ball, because talking helps your team.',
        ],
        'decision' => [
            'hi' => 'You know just when to pass and when to dribble.',
            'mid' => 'You\'re getting better at choosing when to pass and when to dribble.',
            'lo' => 'Have a look up, then choose whether to pass or dribble.',
        ],
    ],
    'Take Ons' => [
        'confidence' => [
            'hi' => 'You\'re so brave when you take on defenders with the ball.',
            'mid' => 'You\'ve been getting braver at dribbling past defenders.',
            'lo' => 'Be brave and have a go at dribbling past a defender.',
        ],
        'technique' => [
            'hi' => 'You keep the ball really close when you dribble.',
            'mid' => 'You\'re getting better at keeping the ball close when you dribble.',
            'lo' => 'Little touches will help you keep the ball close when you dribble.',
        ],
        'speed' => [
            'hi' => 'You go slowly, then zoom off super fast to get past defenders.',
            'mid' => 'You\'re starting to speed up after you beat a defender.',
            'lo' => 'After you beat a defender, zoom away as fast as you can.',
        ],
        'creativity' => [
            'hi' => 'You\'ve been trying lots of clever tricks, and it\'s been brilliant to watch.',
            'mid' => 'You\'re trying new tricks, so keep going.',
            'lo' => 'Have a go at a new trick, and don\'t worry if it doesn\'t work every time.',
        ],
    ],
    'Finishing' => [
        'technique2' => [
            'hi' => 'You\'ve got really good at kicking the ball when you shoot.',
            'mid' => 'Your shooting is getting better every week.',
            'lo' => 'We\'ll keep practising kicking with your laces, with your toes pointing down.',
        ],
        'accuracy' => [
            'hi' => 'Most of your shots go right where you aim them.',
            'mid' => 'More and more of your shots are going towards the goal.',
            'lo' => 'Looking at the goal before you shoot will help the ball go where you want.',
        ],
        'composure' => [
            'hi' => 'You stay calm near the goal, and you\'ve scored some great goals.',
            'mid' => 'You\'re getting calmer when you shoot.',
            'lo' => 'Near the goal, take a big breath and pick your spot, because there\'s no rush.',
        ],
        'selection' => [
            'hi' => 'You know just when to shoot.',
            'mid' => 'You\'re getting better at knowing when to shoot.',
            'lo' => 'When you see the goal, be brave and have a shot.',
        ],
    ],
];

const RP_YOUNG_OBS = [
    'Passing' => [
        'positive' => [
            'You try to make every single pass a good one, and it shows.',
            'You can pass with both feet now, which is really special.',
            'After you pass, you run into space to get the ball back.',
            'You\'ve been making short passes and long passes.',
            'You\'ve been a star in our passing games.',
        ],
        'improve' => [
            'Putting your other foot next to the ball before you pass will help your passes go straight.',
            'Have a look for a friend before the ball comes to you.',
            'Let\'s practise passing with your other foot too.',
            'After you pass, run into a space so you can get the ball back.',
        ],
    ],
    'Shooting' => [
        'positive' => [
            'You\'ve scored some brilliant goals this term.',
            'You can shoot with both feet, which is fantastic.',
            'You\'re always ready to have a shot, and that\'s really brave.',
            'You aim for the corners instead of just kicking it hard.',
            'You\'re always ready for the ball when it comes near the goal.',
        ],
        'improve' => [
            'Aim first and then kick harder, because getting it on target is the most important bit.',
            'When you shoot, keep your head still and lean over the ball.',
            'Let\'s try shooting with your other foot too.',
            'When you see the goal, have a shot and don\'t wait too long.',
        ],
    ],
    'First Touch' => [
        'positive' => [
            'Your first touch is so soft that the ball stays right by your feet.',
            'You stop the ball and then do something clever straight away.',
            'You stay calm and keep the ball, even when other players are close.',
            'You can stop the ball with both feet.',
            'You\'ve been stopping high balls with your thigh and chest.',
        ],
        'improve' => [
            'Keep your foot soft when the ball arrives, so it doesn\'t bounce away.',
            'Look around before the ball comes to you.',
            'Try to push the ball out in front of you with your first touch.',
            'Turn your body so you can see more of the pitch when the ball comes.',
        ],
    ],
    '1v1s' => [
        'positive' => [
            'You\'re never scared to take on a defender.',
            'You\'ve learned some brilliant tricks this term.',
            'After a trick, you zoom off like a rocket.',
            'You\'re really hard to get past when you defend.',
            'When you win the ball back, you go straight on the attack.',
        ],
        'improve' => [
            'Try running at the defender a little bit faster.',
            'After your trick, zoom away as fast as you can.',
            'When you defend, stay on your feet instead of diving in.',
            'When you defend, bend your knees and stand sideways.',
        ],
    ],
    'Battling' => [
        'positive' => [
            'You\'ve won lots of 1 against 1 battles this term.',
            'You stay low and strong, like a superhero.',
            'You react super fast and win lots of loose balls.',
            'You never, ever give up.',
            'You\'ve been a star in all our battling games.',
        ],
        'improve' => [
            'Get a bit closer to the other player before you go for the ball.',
            'Try to stay on your feet instead of falling over.',
            'Be super quick to chase the ball when you win it or lose it.',
            'Bend your knees and stay strong when you go for the ball.',
        ],
    ],
    'Team Play' => [
        'positive' => [
            'You always run to help your friends when they have the ball.',
            'You\'ve been making short passes and long passes to your friends.',
            'You talk to your team and help everyone play together.',
            'You make clever choices with the ball.',
            'You\'re always ready for a pass.',
        ],
        'improve' => [
            'When a friend has the ball, run into a space to help.',
            'Shout your friend\'s name when you want the ball.',
            'Pass a little quicker when a friend is free.',
            'Have a look around before the ball comes to you.',
        ],
    ],
    'Take Ons' => [
        'positive' => [
            'You\'re never scared to take on a defender.',
            'You\'ve learned some amazing tricks this term.',
            'You can dribble with both feet, which is brilliant.',
            'You go slowly, then super fast, and defenders can\'t keep up.',
            'You play with lots of imagination and fun.',
        ],
        'improve' => [
            'Look up while you dribble so you can see where to go.',
            'Let\'s practise dribbling with your other foot too.',
            'Be brave and keep the ball, even in small spaces.',
            'Try lots of different tricks to surprise the defenders.',
        ],
    ],
    'Finishing' => [
        'positive' => [
            'Your shooting has been brilliant this term.',
            'You hit the target again and again.',
            'You stay calm near the goal, just like a real striker.',
            'You chase after your shots in case the ball bounces back.',
            'You know just when to have a shot.',
        ],
        'improve' => [
            'Have more shots at goal, and be brave.',
            'Let\'s practise shooting with your other foot too.',
            'After you shoot, keep running in case the ball bounces back.',
            'When you see the goal, have a shot and don\'t wait too long.',
        ],
    ],
];

const RP_YOUNG_CHALLENGES = [
    'Passing' => [
        1 => 'Pass the ball against a wall 10 times with each foot. Can you do it, {n}?',
        2 => 'Put two teddies on the floor and pass the ball between them. How many can you do?',
        3 => 'Pass the ball to a grown-up 10 times with your other foot.',
    ],
    'Shooting' => [
        1 => 'Shoot at a target 10 times with each foot. Aim first, then kick, {n}!',
        2 => 'Pick a corner before every shot. How many times can you hit it?',
        3 => 'Kick the ball against a wall with your laces 10 times, with your toes pointing down.',
    ],
    'First Touch' => [
        1 => 'Throw a ball at a wall and stop it with a different part of your body each time — foot, thigh, chest!',
        2 => 'Ask a grown-up to roll the ball to you. Stop it with one touch, then pass it back. Try 10!',
        3 => 'Throw the ball up and stop it with one touch when it comes down. How many can you do, {n}?',
    ],
    '1v1s' => [
        1 => 'Dribble at a cone, do a trick, then zoom away. Do it 10 times, {n}!',
        2 => 'Play 1 against 1 with a grown-up — try to dribble past them, then swap and defend. First to 5 wins!',
        3 => 'Practise your defending: bend your knees, get on your toes and shuffle side to side. Ready, steady, go!',
    ],
    'Battling' => [
        1 => 'Do 10 quick side-steps and 10 fast starts — get those quick feet going, {n}!',
        2 => 'Run towards a target, stop quickly and change direction. Do it 10 times!',
        3 => 'Watch some football and count how many brave tackles you see!',
    ],
    'Team Play' => [
        1 => 'Pass the ball against a wall 10 times with each foot. Stop it nicely each time!',
        2 => 'Ask a grown-up to walk around while you pass the ball to them. Can you do 10?',
        3 => 'Watch some football and count how many passes one team makes in a row!',
    ],
    'Take Ons' => [
        1 => 'Practise 10 step-overs, 10 drag-backs and 10 turns — with both feet, {n}!',
        2 => 'Dribble between two cups, turning quickly each time. Do it 10 times with each foot!',
        3 => 'Pretend a cone is a defender — run at it, do a trick and zoom away. 10 times!',
    ],
    'Finishing' => [
        1 => 'Shoot at a target 10 times with each foot. Aim first, then kick!',
        2 => 'Kick the ball against a wall 10 times, first time, without stopping it.',
        3 => 'Have 5 shots from 5 different places. Count your goals and try to beat your score, {n}!',
    ],
];
