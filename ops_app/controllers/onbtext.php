<?php
// Coach onboarding wording (24 Nov 2026), from Matt's Drive folder "Coach Questionnaires & Forms" (November 2026 versions).
declare(strict_types=1);

const ONB_VERSION = 'Nov 2026';

function onb_steps_def(): array
{
    return [
        'details' => ['n' => 1, 'title' => 'Your details', 'blurb' => 'Contact details, emergency contact and pay details.'],
        'safeguarding' => ['n' => 2, 'title' => 'Safeguarding induction', 'blurb' => 'Read the guidance and answer 5 questions.'],
        'contract' => ['n' => 3, 'title' => 'General staff contract', 'blurb' => 'Read and sign your staff agreement.'],
        'conduct' => ['n' => 4, 'title' => 'Conduct and standards', 'blurb' => 'Read the standards and confirm them in 3 groups.'],
    ];
}

function onb_sg_sections(): array
{
    return [
        ['Our responsibility', ['A child is anyone under 18. Their welfare comes first. Treat each player fairly, respect their needs and listen to concerns. Bullying, discrimination, intimidation, humiliation, sexual misconduct and abuse are unacceptable. Report concerns about any child or adult, including patterns of poor practice.']],
        ['Safer recruitment', ['Management must confirm the required identity, reference, suitability and training checks before you start relevant duties. Enhanced DBS and children\'s barred-list checks must be appropriate to the role and legally eligible. Report any new relevant restriction or concern affecting your suitability to work with children.']],
        ['Safe sessions and supervision', [
            '• Check the register, medical or support needs and authorised collection arrangements. Count children at arrival, transitions and departure. Use the agreed handover procedure.',
            '• Follow the staffing and supervision plan, with at least two approved adults present for children\'s activity. Under-18 assistants do not count as supervising adults. Never leave a group unattended; stop or adapt activity if safe cover is lost.',
            '• Check pitches, gates, goals and equipment before use. Keep drinks and unused equipment clear of play. Report hazards and stop unsafe activity.',
            '• Prevent unsupervised access to the car park, main facility or neighbouring pitches. Escalate a missing or uncollected child immediately and keep the remaining group supervised.',
        ]],
        ['Toilets and rest breaks', [
            'Agree toilet trips with the other coach. Use a parent or carer where present, or the agreed camp procedure. Keep the group supervised; never send children around the facility alone.',
            'Respect privacy and avoid isolated one-to-one situations. Enter a cubicle alone with a child only for an immediate safety emergency, then report and record it. Essential personal care needs an approved plan. At parent-led sessions, parents remain responsible for toileting and intimate care.',
            'Allow water and suitable rest breaks. Know the venue\'s weather, emergency and evacuation arrangements and where to get help.',
        ]],
        ['Professional boundaries', [
            'Work where other adults can see you. Use approved parent or carer communication channels. Do not privately message players, add players or parents to personal social accounts for work, offer private lifts or arrange private meetings.',
            'Contact must be appropriate, necessary and in the child\'s interests. Explain it and seek their agreement where possible. Respect personal boundaries. Never use contact as punishment. Necessary first aid or immediate action to prevent harm must not be delayed. Report and record unusual contact or intervention.',
        ]],
        ['First aid and images', ['Know the first aider and emergency arrangements. Get help for injuries, work within your training, record accidents and notify parents. Take or share player images only with management approval, confirmed consent and approved devices and storage. Keep personal information secure.']],
        ['When a child tells you something', [
            '• Listen calmly, take them seriously and reassure them that they were right to tell you.',
            '• Explain that you need to tell someone who can help. Do not promise secrecy or a particular outcome.',
            '• Do not investigate, ask leading questions or confront the person involved.',
            '• Record the child\'s own words, date, time, observations and actions as soon as possible. Use the approved confidential record and report immediately to the safeguarding lead.',
        ]],
        ['Getting the right help', [
            'Immediate danger: call 999 and take safe protective action. Do not wait for management approval.',
            'If the safeguarding lead is unavailable, involved in the concern or has not acted, contact the alternative lead or an external safeguarding service directly. Urgent child protection concerns go to children\'s social care or police. Internal reporting must never delay a referral or an applicable legal reporting duty.',
            'Concerns about an adult working with children must be raised promptly with senior management for advice or referral to the Local Authority Designated Officer (LADO). Allegations meeting LADO criteria must be notified within one working day. If management is implicated or fails to act, contact LADO directly.',
            'Share information only with those who need it to protect the child. Keep records and potential evidence secure; do not delete or circulate them. Ask the safeguarding lead or relevant authority for advice.',
        ]],
    ];
}

function onb_sg_external(): array
{
    return [
        ['Immediate danger', '999'],
        ['Leeds children\'s social care for professionals', '0113 376 0336'],
        ['Leeds emergency duty team out of hours', '0113 535 0600'],
        ['Leeds LADO for concerns about adults', '0113 378 9687 · lado@leeds.gov.uk'],
        ['FA Safeguarding Team', 'safeguarding@thefa.com'],
        ['NSPCC advice', '0808 800 5000 · help@nspcc.org.uk'],
    ];
}

/** Questions: [question, [A, B, C], correct letter] */
function onb_sg_quiz(): array
{
    return [
        1 => ['A player tells you that someone has hurt them. What should you do?', ['A' => 'Promise to keep it secret.', 'B' => 'Listen, reassure them, record their words and report the concern promptly.', 'C' => 'Question the person involved yourself before reporting it.'], 'B'],
        2 => ['A child asks to use the toilet during a session. What should you do?', ['A' => 'Follow the parent or camp supervision procedure and keep the rest of the group supervised.', 'B' => 'Let them go around the facility alone.', 'C' => 'Leave the rest of the group unattended while you help.'], 'A'],
        3 => ['When should you check which children are in your care?', ['A' => 'Only when the session begins.', 'B' => 'Only when a parent asks.', 'C' => 'At arrival, transitions and departure, using the register and handover procedure.'], 'C'],
        4 => ['When may you photograph or film a player?', ['A' => 'Whenever you want a photo for your own social media.', 'B' => 'When management has authorised it, consent is confirmed and the approved process is followed.', 'C' => 'Whenever another coach says it is probably fine.'], 'B'],
        5 => ['A child is in immediate danger. What should you do?', ['A' => 'Call 999, take safe protective action and inform the safeguarding lead as soon as possible.', 'B' => 'Wait until the end of your shift to report it.', 'C' => 'Wait for a manager to authorise an emergency call.'], 'A'],
    ];
}

function onb_contract_intro(): string
{
    return 'This agreement sets out your responsibilities when working with Catalan Soccer. Read it with your individual terms, Safeguarding Induction and Conduct and Standards form. Ask your manager about anything you do not understand before signing.';
}

function onb_contract_party(): string
{
    return 'Catalan Soccer LLP, trading as Catalan Soccer, partnership number OC403770, whose registered office is C/O Goals Soccer Centres, Redcote Lane, Leeds, England, LS4 2AW (Catalan Soccer).';
}

function onb_contract_sections(): array
{
    return [
        ['Your individual terms', 'Your pay or fees, payment arrangements, hours or sessions, working pattern, employment status, holiday entitlement and other role-specific conditions are recorded separately in your individual terms. Those terms form part of the agreement and must be provided and agreed before you start. Catalan Soccer will provide any legally required written particulars within the applicable deadlines. This general agreement does not replace them or remove statutory rights. Legal employment status depends on the actual working relationship. If these documents conflict, your individual terms take priority, subject to law.'],
        ['Duties and professional standards', 'Carry out your agreed duties with reasonable care, skill and attention. Follow lawful and reasonable instructions, safeguarding procedures, the Conduct and Standards form and venue safety rules. Be ready at the agreed start or setup time, wear the required coaching kit and treat children, parents, colleagues and visitors respectfully. Discrimination, bullying, harassment and abusive behaviour are unacceptable.'],
        ['Safeguarding and suitability', 'Complete the induction, required training and role-appropriate checks before undertaking duties for which they are required. Maintain qualifications required for your role. Report safeguarding concerns immediately; call 999 if someone is in immediate danger. Tell the safeguarding lead promptly about relevant restrictions or changes affecting your suitability to work with children, subject to lawful disclosure requirements. Do not arrange an unapproved person to cover a shift or supervise children.'],
        ['Attendance and Catalan App check in', 'Attend the shifts or sessions you have agreed to undertake. Complete and submit your check-in via the Catalan App on the day of every shift, using accurate information. Do not check in for another person. Report lateness, incorrect records or App problems promptly to the duty manager. If the App is unavailable, notify the duty manager on the same day so attendance can be recorded and the App record corrected as soon as possible. An App error does not remove entitlement to payment lawfully due for work completed.'],
        ['Holidays and planned absence', 'Submit all holiday requests through the Catalan Staff App, normally at least four weeks before the requested leave. Wait for written approval in the App before treating dates as authorised. Requests will be considered fairly, taking account of staffing, safeguarding and applicable leave rights. Short-notice requests will be considered in exceptional circumstances. If the App is unavailable, contact your manager promptly and record the request once access returns. This process does not limit statutory holiday or other protected leave rights.'],
        ['Sickness and urgent absence', 'If you cannot attend or may be late, contact the duty manager as soon as reasonably possible, ideally before your shift begins. Provide the information reasonably needed to arrange safe cover and follow the sickness reporting requirements in your individual terms. Unexpected illness, emergencies, bereavement and protected leave will be considered under the relevant policies and legal rights. Keep your manager informed of your expected return where practicable.'],
        ['Safety and equipment', 'Take reasonable care of your own safety and the safety of others. Check the playing area and equipment, report hazards and injuries promptly and stop unsafe activities. Follow emergency and first-aid procedures within your training. Keep registers and handovers accurate. Care for equipment and kit, report loss or damage and return items when requested. Catalan Soccer remains responsible for its own safety and insurance obligations. Any role-specific insurance requirement must be agreed separately.'],
        ['Information and confidentiality', 'Use personal information only for authorised work and keep it secure. Follow approved communication and storage procedures and applicable data protection law, including UK GDPR and the Data Protection Act 2018. Take, share or retain children\'s images only with the required permission and authorisation. Report lost information, accidental disclosure or unauthorised images promptly. Protect confidential business information during and after your work. This does not prevent safeguarding reports, protected whistleblowing, reports to authorities, legal advice or disclosures permitted or required by law.'],
        ['Other work and Catalan Soccer materials', 'Other work must not interfere with agreed duties, compromise safety or misuse confidential information. Disclose actual conflicts of interest so they can be managed fairly. Catalan Soccer\'s existing materials, records, branding and equipment remain its property. Ownership of original work created specifically for Catalan Soccer must be recorded in your individual terms. Pre-existing materials remain yours unless otherwise agreed in writing.'],
        ['Payments and expenses', 'Payment and any invoicing requirements follow your individual terms. Expenses must be approved in advance and supported by receipts unless otherwise agreed. Deductions will be made only where lawful and properly authorised.'],
        ['Concerns and ending the agreement', 'Raise work concerns with your manager, or another senior manager if the concern involves them. Use the safeguarding procedure for child welfare concerns. Catalan Soccer will consider concerns and alleged breaches fairly under the applicable procedure. Protective removal from child-facing duties may be necessary while concerns are assessed, without prejudging the outcome; pay and other rights follow the applicable terms and law. Notice and termination arrangements are in your individual terms, subject to statutory minimums. Gross misconduct may justify termination without notice after an appropriate process. On leaving, return property and hand over records securely; do not delete records that must be retained.'],
        ['Changes and governing law', 'Changes to contractual terms must be agreed and recorded in writing. Catalan Soccer will communicate policy updates and make current versions available. This agreement is governed by the law of England and Wales and does not restrict statutory rights or access to an employment tribunal.'],
    ];
}

function onb_contract_confirm(): string
{
    return 'I confirm that I have read and understood this agreement and the associated safeguarding and conduct documents, received my individual terms and had an opportunity to ask questions. I agree to follow these terms and procedures.';
}

/** [section => [statement 1..33]] numbered continuously */
function onb_conduct(): array
{
    return [
        'Safeguarding and supervision' => [
            1 => 'I will follow the agreed toilet-supervision procedure, using a parent, carer or authorised staff member. I will respect privacy and avoid isolated one-to-one situations.',
            'I will not add players or their parents or carers to personal social media, or privately message players. I will use approved Catalan Soccer channels.',
            'I will not leave children on a pitch without an authorised coach supervising them.',
            'I will avoid unnecessary physical contact. High fives and fist bumps must be welcomed. Necessary first aid or safety contact must follow safeguarding procedures.',
            'I will not allow a child to leave a pitch or go to the main facility unsupervised.',
            'I will ensure that players are supervised whenever they are on the pitches.',
            'I will use my phone on the pitch only for emergencies, authorised work or another use approved by management.',
            'I will keep all glass items, including glass jugs and bottles, off the pitches.',
            'I will arrange safe collection of forgotten drinks and will not let children run off the pitch to retrieve them.',
            'I will use constructive, respectful language and will not belittle, shame or make negative personal remarks about players.',
            'I will not organise or allow chase or tag games in or around the facility.',
            'I will report injuries immediately, obtain first aid when needed and complete the required incident report.',
            'I will not strike a ball at full power during a demonstration when a goalkeeper is present.',
            'I will demonstrate skills without initiating physical contact with players, except where necessary for immediate safety.',
            'I will listen to bullying concerns, take them seriously and report them through the safeguarding process.',
            'I will not use foul, abusive or explicit language, or discuss adult or sexual content around children.',
            'I will photograph or film players only with management authorisation, approved arrangements and the required consent.',
            'If a personal device is expressly authorised, I will transfer images securely and delete local copies by the end of the day. I will preserve potential safeguarding evidence and seek advice before deletion.',
            'I will know which players are in my group and where they are, using headcounts and registers as instructed.',
        ],
        'Presentation and professionalism' => [
            20 => 'I will remain attentive during setup, sessions and collection. I will sit only for an agreed break, coaching, first aid or a health or accessibility need.',
            'I will arrive suitably dressed and be ready to work at the agreed start or setup time.',
            'I will give every player and parent or carer a warm welcome.',
            'I will coach actively, move around the pitch when appropriate and bring warmth and energy to sessions.',
            'I will not lean on crossbars. While supervising, I will avoid sitting on pitch floors or leaning on walls, except for coaching, first aid or an agreed adjustment.',
            'I will keep unused equipment tidy in its designated area, clear of pitch edges, exits and walkways.',
            'I will keep players\' drinks safely off the playing area.',
            'I will engage positively with new and existing players during rest breaks while respecting their need to rest.',
        ],
        'Equipment care' => [
            28 => 'I will check the pitches after each session and remove all equipment.',
            'I will keep bib bags covered and protected from rain.',
            'I will arrange prompt, safe retrieval of balls from neighbouring pitches without entering active play or leaving children unsupervised.',
            'I will keep spare bibs in bib bags and off the rubber flooring.',
            'I will return equipment to its designated storage area and report missing or damaged items.',
            'I will not take, use or borrow Catalan Soccer equipment for personal gain.',
        ],
    ];
}

function onb_conduct_intro(): string
{
    return 'These standards apply to weekly sessions, holiday camps and other Catalan Soccer duties. Ask about anything unclear before starting. Breaches may lead to appropriate action under our procedures and your contractual arrangements.';
}

function onb_conduct_confirm(): string
{
    return 'I have read and understood these standards. I agree to follow them during all Catalan Soccer duties, raise concerns promptly and ask for guidance whenever I am unsure.';
}

/** Conduct standards in 3 groups to read and confirm (one tick per group instead of 33, Matt 24 Nov 2026). */
function onb_conduct_groups(): array
{
    $flat = [];
    foreach (onb_conduct() as $sec => $items) {
        foreach ($items as $n => $t) {
            $flat[$n] = [$sec, $t];
        }
    }
    $o = [];
    $seen = [];
    foreach ([[1, 10], [11, 19], [20, 33]] as $i => [$a, $b]) {
        $secs = [];
        $used = [];
        for ($n = $a; $n <= $b; $n++) {
            [$s, $t] = $flat[$n];
            $secs[isset($seen[$s]) ? $s . ' (continued)' : $s][$n] = $t;
            $used[$s] = true;
        }
        $seen += $used;
        $o[$i + 1] = ['from' => $a, 'to' => $b, 'sections' => $secs];
    }
    return $o;
}
