<?php
/* Technique guides: coach-facing guides built from Catalan Soccer's YouTube videos.
   They live in the session catalogue (coaching_sessions) under topics whose kind is 'technique'. */

/** YouTube video id from a watch / youtu.be / shorts / embed link (or a bare id). */
function tg_video_id(?string $url): ?string
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    if (preg_match('~^[\w-]{11}$~', $url)) {
        return $url;
    }
    if (preg_match('~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
        return $m[1];
    }
    return null;
}

/** Clean a video link for saving: always stored as a standard watch URL. */
function tg_clean_video(mixed $url): ?string
{
    $id = tg_video_id(is_string($url) ? $url : '');
    return $id ? 'https://www.youtube.com/watch?v=' . $id : null;
}

function tg_is_technique_topic(?int $topicId): bool
{
    return $topicId && Db::value("SELECT kind FROM session_topics WHERE id = ?", [$topicId]) === 'technique';
}

/** GET /coach/technique — technique topics with their guides. */
function coach_technique(): void
{
    sesscat_coach_require();
    $age = (string) input('age', '');
    if (!isset(sesscat_ages()[$age])) {
        $age = '';
    }
    $rows = Db::all(
        "SELECT s.id, s.title, s.subtitle, s.summary, s.age_groups, s.video_url, t.id AS topic_id, t.name AS topic_name
         FROM coaching_sessions s JOIN session_topics t ON t.id = s.topic_id
         WHERE t.kind = 'technique' AND s.status = 'published'" . ($age ? ' AND FIND_IN_SET(?, s.age_groups)' : '') . '
         ORDER BY t.sort_order, t.name, s.title',
        $age ? [$age] : []
    );
    $byTopic = [];
    foreach ($rows as $r) {
        $byTopic[$r['topic_id']]['name'] = $r['topic_name'];
        $byTopic[$r['topic_id']]['guides'][] = $r;
    }
    render('techguide/list', compact('byTopic', 'age') + ['title' => 'Technique guides', 'coachTab' => 'technique'], 'layout/coach');
}
