<!DOCTYPE html>
{{--
    Runs on the content host, in a frame of the LMS page. The package looks for its LMS in the window
    around it and finds the object that is made here. What the package reports goes to the LMS page as
    a message (resources/js/package-player.js), and the LMS decides what it means.
--}}
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lesson</title>
    <style>html, body { height: 100%; margin: 0; overflow: hidden; background: #fff } iframe { display: block; width: 100%; height: 100%; border: 0 }</style>
</head>
<body>
<iframe id="package" title="Lesson" allow="fullscreen; autoplay" allowfullscreen></iframe>
<script>
(() => {
    const parentOrigin = {{ Js::from($parent) }};
    const is2004 = {{ Js::from($package->version === '2004') }};
    const launch = {{ Js::from(route('package.player', ['token' => $token], absolute: false).'/files/'.$package->launchUrl()) }};
    const MAX_TEXT = 64000;
    const CHILDREN = is2004 ? {
        'cmi._version': '1.0', 'cmi.score._children': 'scaled,raw,min,max', 'cmi.learner_preference._children': 'audio_level,language,delivery_speed,audio_captioning',
        'cmi.objectives._children': 'id,score,success_status,completion_status,progress_measure,description', 'cmi.interactions._children': 'id,type,objectives,timestamp,correct_responses,weighting,learner_response,result,latency,description',
        'cmi.comments_from_learner._children': 'comment,location,timestamp', 'cmi.comments_from_lms._children': 'comment,location,timestamp',
    } : {
        'cmi._version': '3.4', 'cmi._children': 'core,suspend_data,launch_data,comments,comments_from_lms,objectives,student_data,student_preference,interactions',
        'cmi.core._children': 'student_id,student_name,lesson_location,credit,lesson_status,entry,score,total_time,lesson_mode,exit,session_time', 'cmi.core.score._children': 'raw,min,max',
        'cmi.objectives._children': 'id,score,status', 'cmi.student_data._children': 'mastery_score,max_time_allowed,time_limit_action', 'cmi.student_preference._children': 'audio,language,speed,text',
        'cmi.interactions._children': 'id,objectives,time,type,correct_responses,weighting,student_response,result,latency',
    };
    const READ_ONLY = is2004
        ? /^cmi\.(learner_id|learner_name|credit|entry|mode|launch_data|total_time|scaled_passing_score|completion_threshold|max_time_allowed|time_limit_action|comments_from_lms)/
        : /^cmi\.(core\.(student_id|student_name|credit|entry|total_time|lesson_mode)|launch_data|student_data|comments_from_lms)/;
    const WRITE_ONLY = is2004 ? ['cmi.exit', 'cmi.session_time'] : ['cmi.core.exit', 'cmi.core.session_time'];
    const ALLOWED = is2004
        ? { 'cmi.completion_status': ['completed', 'incomplete', 'not attempted', 'unknown'], 'cmi.success_status': ['passed', 'failed', 'unknown'] }
        : { 'cmi.core.lesson_status': ['passed', 'completed', 'failed', 'incomplete', 'browsed'] };
    const RANGE = is2004 ? { 'cmi.score.scaled': [-1, 1] } : { 'cmi.core.score.raw': [0, 100] };
    // Not open, unknown name, read only, write only, no value yet, wrong value, already open.
    const ERROR = is2004 ? { closed: '132', unknown: '401', readOnly: '404', writeOnly: '405', empty: '403', wrong: '406', open: '103' } : { closed: '301', unknown: '201', readOnly: '403', writeOnly: '404', empty: '0', wrong: '405', open: '101' };
    const TEXT = { 0: 'No error', 101: 'General exception', 103: 'Already initialized', 132: 'Not initialized', 201: 'Invalid argument', 301: 'Not initialized', 401: 'Undefined element', 403: 'Element not available', 404: 'Element not available', 405: 'Incorrect value or not readable', 406: 'Incorrect value' };

    let data = {}, isOpen = false, error = '0', timer = null, lastSent = '', secondsBefore = 0;
    const startedAt = Date.now();
    const seconds = () => Math.min(10000000, secondsBefore + Math.round((Date.now() - startedAt) / 1000));
    const clock = (total) => [Math.floor(total / 3600), Math.floor(total / 60) % 60, total % 60].map((part) => String(part).padStart(2, '0'));

    const fill = (start) => {
        secondsBefore = start.seconds;
        const [hours, minutes, rest] = clock(start.seconds);
        const entry = start.isResumed ? 'resume' : 'ab-initio';

        data = is2004 ? {
            'cmi.learner_id': start.learner, 'cmi.learner_name': start.name, 'cmi.credit': 'credit', 'cmi.mode': 'normal', 'cmi.entry': entry, 'cmi.launch_data': start.launchData,
            'cmi.completion_status': start.isResumed ? start.completion : 'unknown', 'cmi.success_status': start.success, 'cmi.total_time': `PT${Number(hours)}H${Number(minutes)}M${Number(rest)}S`,
            'cmi.learner_preference.audio_level': '1', 'cmi.learner_preference.language': '', 'cmi.learner_preference.delivery_speed': '1', 'cmi.learner_preference.audio_captioning': '0',
            ...(start.location === '' ? {} : { 'cmi.location': start.location }), ...(start.suspendData === '' ? {} : { 'cmi.suspend_data': start.suspendData }),
            ...(start.score === null ? {} : { 'cmi.score.raw': String(start.score), 'cmi.score.scaled': String(start.score / 100), 'cmi.score.min': '0', 'cmi.score.max': '100' }),
            ...(start.passingScore === null ? {} : { 'cmi.scaled_passing_score': String(start.passingScore / 100) }),
        } : {
            'cmi.core.student_id': start.learner, 'cmi.core.student_name': start.name, 'cmi.core.credit': 'credit', 'cmi.core.lesson_mode': 'normal', 'cmi.core.entry': entry, 'cmi.launch_data': start.launchData,
            'cmi.core.lesson_status': start.success !== 'unknown' ? start.success : (start.isResumed ? start.completion : 'not attempted'), 'cmi.core.total_time': `${hours.padStart(4, '0')}:${minutes}:${rest}`,
            'cmi.core.lesson_location': start.location, 'cmi.suspend_data': start.suspendData, 'cmi.comments': '', 'cmi.comments_from_lms': '',
            'cmi.core.score.raw': start.score === null ? '' : String(start.score), 'cmi.core.score.min': '', 'cmi.core.score.max': '',
            'cmi.student_data.mastery_score': start.passingScore === null ? '' : String(start.passingScore), 'cmi.student_data.max_time_allowed': '', 'cmi.student_data.time_limit_action': '',
            'cmi.student_preference.audio': '0', 'cmi.student_preference.language': '', 'cmi.student_preference.speed': '0', 'cmi.student_preference.text': '0',
        };
    };

    const number = (name) => (data[name] ?? '') === '' || isNaN(data[name]) ? null : Number(data[name]);
    const percent = (value) => Math.min(100, Math.max(0, value));

    const score = () => {
        if (! is2004) { return number('cmi.core.score.raw') }

        const [scaled, raw, min, max] = ['scaled', 'raw', 'min', 'max'].map((part) => number(`cmi.score.${part}`));

        if (scaled !== null) { return percent(scaled * 100) }
        if (raw === null) { return null }

        return percent(max !== null && max > (min ?? 0) ? ((raw - (min ?? 0)) / (max - (min ?? 0))) * 100 : raw);
    };

    const report = () => {
        const status = data['cmi.core.lesson_status'];

        return {
            completion: (is2004 ? data['cmi.completion_status'] === 'completed' : ['passed', 'failed', 'completed'].includes(status)) ? 'completed' : 'incomplete',
            success: is2004 ? data['cmi.success_status'] : (['passed', 'failed'].includes(status) ? status : 'unknown'),
            score: score(),
            location: (is2004 ? data['cmi.location'] : data['cmi.core.lesson_location']) ?? '',
            suspend_data: data['cmi.suspend_data'] ?? '',
        };
    };

    const send = () => {
        clearTimeout(timer);
        const now = report(), text = JSON.stringify(now);

        if (text !== lastSent) {
            lastSent = text;
            window.parent.postMessage({ type: 'package-save', state: { ...now, seconds: seconds() } }, parentOrigin);
        }
    };

    const answer = (value, code = '0') => { error = code; return value };

    const open = () => {
        if (isOpen) { return answer('false', ERROR.open) }

        isOpen = true;

        return answer('true');
    };

    const close = () => {
        if (! isOpen) { return answer('false', ERROR.closed) }

        isOpen = false;
        send();

        return answer('true');
    };

    const commit = () => {
        if (! isOpen) { return answer('false', ERROR.closed) }

        send();

        return answer('true');
    };

    const get = (name) => {
        name = String(name);

        if (! isOpen) { return answer('', ERROR.closed) }
        if (name in CHILDREN) { return answer(CHILDREN[name]) }
        if (WRITE_ONLY.includes(name)) { return answer('', ERROR.writeOnly) }

        if (name.endsWith('._count')) {
            const start = name.slice(0, - '_count'.length);

            return answer(String(new Set(Object.keys(data).filter((key) => key.startsWith(start)).map((key) => key.slice(start.length).split('.')[0])).size));
        }

        if (name in data) { return answer(data[name]) }

        return answer('', name.startsWith('cmi.') ? ERROR.empty : ERROR.unknown);
    };

    const set = (name, value) => {
        [name, value] = [String(name), String(value)];

        if (! isOpen) { return answer('false', ERROR.closed) }
        if (! name.startsWith('cmi.')) { return answer('false', ERROR.unknown) }
        if (READ_ONLY.test(name) || /\._(children|count|version)$/.test(name)) { return answer('false', ERROR.readOnly) }

        const range = RANGE[name];

        if (value.length > MAX_TEXT || (ALLOWED[name] && ! ALLOWED[name].includes(value)) || (range && value !== '' && (isNaN(value) || Number(value) < range[0] || Number(value) > range[1]))) {
            return answer('false', ERROR.wrong);
        }

        data[name] = value;
        // Many packages never ask to save, and a learner can close the page at any time.
        clearTimeout(timer);
        timer = setTimeout(send, 700);

        return answer('true');
    };

    const names = is2004
        ? ['Initialize', 'Terminate', 'GetValue', 'SetValue', 'Commit', 'GetLastError', 'GetErrorString', 'GetDiagnostic']
        : ['LMSInitialize', 'LMSFinish', 'LMSGetValue', 'LMSSetValue', 'LMSCommit', 'LMSGetLastError', 'LMSGetErrorString', 'LMSGetDiagnostic'];
    const functions = [open, close, get, set, commit, () => error, (code) => TEXT[code] ?? '', (code) => TEXT[code] ?? ''];
    window[is2004 ? 'API_1484_11' : 'API'] = Object.fromEntries(names.map((name, index) => [name, functions[index]]));

    window.addEventListener('message', (event) => {
        const frame = document.getElementById('package');

        if (event.source !== window.parent || event.origin !== parentOrigin || event.data?.type !== 'package-start' || frame.hasAttribute('src')) { return }

        fill(event.data.start);
        lastSent = JSON.stringify(report());
        frame.src = launch;
    });
    window.addEventListener('pagehide', send);
    window.parent.postMessage({ type: 'package-ready' }, parentOrigin);
})();
</script>
</body>
</html>
