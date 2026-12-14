/**
 * a11yQuiz — taker interface.
 * One quiz per container. Plain JS, no dependencies.
 */
( function () {
    'use strict';

    var root = document.getElementById( 'a11yquiz-app' );
    if ( ! root ) return;

    var API       = root.getAttribute( 'data-api' );
    var NONCE     = root.getAttribute( 'data-nonce' );
    var QUIZ_ID   = parseInt( root.getAttribute( 'data-quiz-id' ), 10 );
    var LOGIN_URL = root.getAttribute( 'data-login-url' );
    var STORE_KEY = 'a11yquiz_attempt_' + QUIZ_ID;

    var state = {
        info    : null,
        attempt : null,   // payload from the server
        index   : 0,      // current question (single mode)
        answers : {},     // question id -> saved answer object
        pending : {},     // question id -> promise of an in-flight save
        locked  : {},     // question id -> true once feedback was shown (immediate mode)
        feedback: {},     // question id -> feedback object
        confirmUnanswered: false
    };

    // ---------------------------------------------------------------- helpers

    function esc( s ) {
        return String( s == null ? '' : s )
            .replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' )
            .replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );
    }

    function store( token ) {
        try { if ( token ) localStorage.setItem( STORE_KEY, token ); else localStorage.removeItem( STORE_KEY ); } catch ( e ) {}
    }
    function stored() {
        try { return localStorage.getItem( STORE_KEY ); } catch ( e ) { return null; }
    }

    async function api( method, path, body ) {
        var opts = {
            method: method,
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': NONCE, 'Accept': 'application/json' }
        };
        if ( body !== undefined ) {
            opts.headers[ 'Content-Type' ] = 'application/json';
            opts.body = JSON.stringify( body );
        }
        var res = await fetch( API + path, opts );
        var data = null;
        try { data = await res.json(); } catch ( e ) {}
        if ( ! res.ok ) {
            var err = new Error( ( data && data.message ) || 'Something went wrong. Please try again.' );
            err.status = res.status;
            throw err;
        }
        return data;
    }

    // Shell: a polite live region plus the stage that views render into.
    root.innerHTML =
        '<div class="aq-live" role="status" aria-live="polite" aria-atomic="true"></div>' +
        '<div class="aq-stage"></div>';
    var live  = root.querySelector( '.aq-live' );
    var stage = root.querySelector( '.aq-stage' );

    function announce( msg ) {
        live.textContent = '';
        window.setTimeout( function () { live.textContent = msg; }, 40 );
    }

    /** Replace the stage and move focus to its heading so screen reader users land in the right place. */
    function show( html, focusSel ) {
        stage.innerHTML = html;
        var el = stage.querySelector( focusSel || '[data-focus]' );
        if ( el ) { el.setAttribute( 'tabindex', '-1' ); el.focus( { preventScroll: false } ); }
    }

    function plural( n, one, many ) { return n + ' ' + ( n === 1 ? one : many ); }

    function questions() { return ( state.attempt && state.attempt.questions ) || []; }
    function settings()  { return ( state.attempt && state.attempt.settings ) || ( state.info && state.info.settings ) || {}; }
    function effectiveFeedback() {
        var s = settings();
        // "Check as you go" only makes sense one question at a time.
        return ( s.feedback === 'immediate' && s.mode === 'page' ) ? 'after' : s.feedback;
    }

    function hasAnswer( q ) {
        var a = state.answers[ q.id ];
        if ( ! a ) return false;
        if ( q.type === 'multi_select' ) return Array.isArray( a.choices ) && a.choices.length > 0;
        if ( q.type === 'slider' )       return a.value !== undefined && a.value !== null;
        if ( q.type === 'short_answer' || q.type === 'long_answer' ) return typeof a.text === 'string' && a.text.trim() !== '';
        return !! a.choice;
    }

    // ---------------------------------------------------------------- boot

    async function boot() {
        show( '<p class="aq-loading">Loading quiz…</p>' );
        try {
            state.info = await api( 'GET', '/quiz/' + QUIZ_ID );
        } catch ( e ) {
            show( '<div class="aq-card"><h2 data-focus>Quiz not available</h2><p>' + esc( e.message ) + '</p></div>' );
            return;
        }

        var token = stored();
        if ( token ) {
            try {
                loadAttempt( await api( 'GET', '/attempt/' + token ), true );
                return;
            } catch ( e ) {
                store( null ); // stale or not ours; fall through to the start screen
            }
        }
        renderStart();
    }

    function loadAttempt( payload, resumed ) {
        state.attempt = payload;
        store( payload.token );
        state.answers = {}; state.locked = {}; state.feedback = {}; state.confirmUnanswered = false;

        if ( payload.status === 'submitted' ) { renderResults( payload.results, payload ); return; }

        questions().forEach( function ( q ) {
            if ( q.answer ) {
                state.answers[ q.id ] = q.answer;
                if ( effectiveFeedback() === 'immediate' ) state.locked[ q.id ] = true;
            }
        } );

        if ( settings().mode === 'page' ) {
            renderPage( resumed );
        } else {
            var first = questions().findIndex( function ( q ) { return ! state.locked[ q.id ] && ! hasAnswer( q ); } );
            state.index = Math.min( payload.current_index || 0, questions().length - 1 );
            if ( resumed && first > -1 && state.index < first && effectiveFeedback() === 'immediate' ) state.index = first;
            renderQuestion( resumed );
        }
    }

    // ---------------------------------------------------------------- start screen

    function renderStart( errorMsg, fieldErrors ) {
        var info = state.info, s = info.settings, left = info.attempts_left;
        fieldErrors = fieldErrors || {};

        var facts =
            '<li>' + plural( info.question_count, 'question', 'questions' ) + '</li>' +
            '<li>Pass mark: ' + s.pass_mark + '%</li>' +
            '<li>Attempts: ' + ( s.attempts_allowed === 0 ? 'unlimited' : s.attempts_allowed ) +
                ( left !== null && info.logged_in ? ' (' + left + ' left)' : '' ) + '</li>' +
            '<li>' + ( s.mode === 'page' ? 'All questions on one page' : 'One question at a time' ) + '</li>' +
            '<li>' + ( { immediate: 'You see the answer after each question', after: 'You see your answers when you finish', never: 'Answers are not shown' }[ s.feedback ] ) + '</li>';

        var body;
        if ( info.question_count === 0 ) {
            body = '<p>This quiz has no questions yet.</p>';
        } else if ( s.access === 'login' && ! info.logged_in ) {
            body = '<p>You need to be logged in to take this quiz.</p>' +
                   '<p><a class="aq-btn aq-btn--primary" href="' + esc( LOGIN_URL ) + '">Log in to start</a></p>';
        } else if ( left === 0 && ! info.in_progress ) {
            body = '<p role="status"><strong>You have used all your attempts for this quiz.</strong></p>';
        } else {
            var who = '';
            if ( ! info.logged_in ) {
                who =
                    '<div class="aq-field">' +
                      '<label for="aq-name">Your name</label>' +
                      '<input id="aq-name" name="name" type="text" autocomplete="name" required' +
                        ( fieldErrors.name ? ' aria-invalid="true" aria-describedby="aq-name-err"' : '' ) + '>' +
                      ( fieldErrors.name ? '<p class="aq-error" id="aq-name-err">' + esc( fieldErrors.name ) + '</p>' : '' ) +
                    '</div>' +
                    '<div class="aq-field">' +
                      '<label for="aq-email">Your email</label>' +
                      '<input id="aq-email" name="email" type="email" autocomplete="email" required' +
                        ( fieldErrors.email ? ' aria-invalid="true" aria-describedby="aq-email-err"' : '' ) + '>' +
                      ( fieldErrors.email ? '<p class="aq-error" id="aq-email-err">' + esc( fieldErrors.email ) + '</p>' : '' ) +
                    '</div>';
            } else {
                who = '<p>Taking this quiz as <strong>' + esc( info.user_name ) + '</strong>.</p>';
            }
            body =
                '<form class="aq-form" id="aq-start" novalidate>' + who +
                ( errorMsg ? '<p class="aq-alert" role="alert">' + esc( errorMsg ) + '</p>' : '' ) +
                '<button type="submit" class="aq-btn aq-btn--primary">' + ( info.in_progress ? 'Continue quiz' : 'Start quiz' ) + '</button>' +
                '</form>';
        }

        show(
            '<div class="aq-card">' +
              '<h2 data-focus>' + esc( info.quiz.title ) + '</h2>' +
              ( info.quiz.description ? '<div class="aq-desc">' + info.quiz.description + '</div>' : '' ) +
              '<ul class="aq-facts">' + facts + '</ul>' + body +
            '</div>'
        );

        var form = document.getElementById( 'aq-start' );
        if ( form ) {
            form.addEventListener( 'submit', onStart );
            if ( errorMsg || fieldErrors.name || fieldErrors.email ) {
                var bad = form.querySelector( '[aria-invalid="true"]' );
                if ( bad ) bad.focus();
            }
        }
    }

    async function onStart( ev ) {
        ev.preventDefault();
        var f = ev.target, name = f.name ? f.name.value.trim() : '', email = f.email ? f.email.value.trim() : '';
        var errs = {};
        if ( ! state.info.logged_in ) {
            if ( ! name ) errs.name = 'Enter your name.';
            if ( ! /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test( email ) ) errs.email = 'Enter a valid email address, like name@example.com.';
        }
        if ( errs.name || errs.email ) { renderStart( null, errs ); return; }

        var btn = f.querySelector( 'button[type=submit]' );
        btn.disabled = true; btn.textContent = 'Starting…';
        try {
            var payload = await api( 'POST', '/attempt/start', { quiz_id: QUIZ_ID, name: name, email: email } );
            loadAttempt( payload, payload.resumed );
        } catch ( e ) {
            renderStart( e.message );
        }
    }

    // ---------------------------------------------------------------- question controls

    function controlsFor( q, disabled ) {
        var a = state.answers[ q.id ] || {}, dis = disabled ? ' disabled' : '', out = '';

        if ( q.type === 'multiple_choice' || q.type === 'true_false' || q.type === 'poll' ) {
            Object.keys( q.options ).forEach( function ( l ) {
                out += '<label class="aq-option"><input type="radio" name="q' + q.id + '" value="' + l + '"' +
                       ( a.choice === l ? ' checked' : '' ) + dis + '>' +
                       '<span class="aq-option__text"><span class="aq-letter" aria-hidden="true">' + l.toUpperCase() + '</span> ' + esc( q.options[ l ] ) + '</span></label>';
            } );
        } else if ( q.type === 'multi_select' ) {
            var chosen = a.choices || [];
            Object.keys( q.options ).forEach( function ( l ) {
                out += '<label class="aq-option"><input type="checkbox" name="q' + q.id + '" value="' + l + '"' +
                       ( chosen.indexOf( l ) > -1 ? ' checked' : '' ) + dis + '>' +
                       '<span class="aq-option__text"><span class="aq-letter" aria-hidden="true">' + l.toUpperCase() + '</span> ' + esc( q.options[ l ] ) + '</span></label>';
            } );
        } else if ( q.type === 'slider' ) {
            var sl = q.slider, val = ( a.value !== undefined && a.value !== null ) ? a.value : ( sl.min + sl.max ) / 2;
            out += '<div class="aq-slider">' +
                   '<label for="aq-r' + q.id + '">Slide to your answer</label>' +
                   '<input type="range" id="aq-r' + q.id + '" data-slider="' + q.id + '" min="' + sl.min + '" max="' + sl.max + '" step="' + sl.step + '" value="' + val + '"' + dis + '>' +
                   '<div class="aq-slider__scale" aria-hidden="true"><span>' + sl.min + '</span><span>' + sl.max + '</span></div>' +
                   '<label for="aq-n' + q.id + '">Or type a number</label>' +
                   '<input type="number" id="aq-n' + q.id + '" data-slider-num="' + q.id + '" min="' + sl.min + '" max="' + sl.max + '" step="' + sl.step + '" inputmode="decimal"' +
                     ( hasAnswer( q ) ? ' value="' + esc( a.value ) + '"' : '' ) + dis + '>' +
                   ( hasAnswer( q ) ? '' : '<p class="aq-hint">You have not answered yet. Move the slider or type a number.</p>' ) +
                   '</div>';
        } else if ( q.type === 'short_answer' ) {
            out += '<label for="aq-t' + q.id + '">Your answer</label>' +
                   '<input type="text" id="aq-t' + q.id + '" data-text="' + q.id + '" value="' + esc( a.text || '' ) + '" autocomplete="off"' + dis + '>';
        } else if ( q.type === 'long_answer' ) {
            out += '<label for="aq-t' + q.id + '">Your answer</label>' +
                   '<textarea id="aq-t' + q.id + '" data-text="' + q.id + '" rows="6"' + dis + '>' + esc( a.text || '' ) + '</textarea>';
        }
        return out;
    }

    function legendHint( q ) {
        if ( q.type === 'multi_select' ) return ' <span class="aq-hint">(select all that apply)</span>';
        if ( q.type === 'poll' )         return ' <span class="aq-hint">(this is a poll, so there is no right answer)</span>';
        return '';
    }

    function questionBlock( q, n, total, headingTag, disabled ) {
        var pts = q.type === 'poll' ? 'no points' : plural( q.points, 'point', 'points' );
        return '<' + headingTag + ' class="aq-qhead" id="aq-qh' + q.id + '"' + ( headingTag === 'h2' ? ' data-focus' : '' ) + '>' +
                 'Question ' + n + ' of ' + total + ' <span class="aq-points">(' + pts + ')</span></' + headingTag + '>' +
               '<fieldset class="aq-fieldset" data-qid="' + q.id + '"' + ( disabled ? ' disabled' : '' ) + '>' +
                 '<legend class="aq-legend">' + q.text + legendHint( q ) + '</legend>' +
                 controlsFor( q, disabled ) +
               '</fieldset>' +
               '<p class="aq-save" id="aq-save' + q.id + '" aria-live="polite"></p>';
    }

    // ---------------------------------------------------------------- saving

    function readAnswer( q, scope ) {
        if ( q.type === 'multiple_choice' || q.type === 'true_false' || q.type === 'poll' ) {
            var r = scope.querySelector( 'input[name="q' + q.id + '"]:checked' );
            return r ? { choice: r.value } : null;
        }
        if ( q.type === 'multi_select' ) {
            var boxes = scope.querySelectorAll( 'input[name="q' + q.id + '"]:checked' );
            var vals = []; boxes.forEach( function ( b ) { vals.push( b.value ); } );
            return { choices: vals };
        }
        if ( q.type === 'slider' ) {
            var n = scope.querySelector( '[data-slider-num="' + q.id + '"]' );
            var rg = scope.querySelector( '[data-slider="' + q.id + '"]' );
            var v = ( n && n.value !== '' ) ? n.value : ( rg ? rg.value : '' );
            return v === '' ? null : { value: parseFloat( v ) };
        }
        var t = scope.querySelector( '[data-text="' + q.id + '"]' );
        return { text: t ? t.value : '' };
    }

    function setSaveText( qid, text ) {
        var el = document.getElementById( 'aq-save' + qid );
        if ( el ) el.textContent = text;
    }

    function saveAnswer( q, ans, index ) {
        state.answers[ q.id ] = ans;
        setSaveText( q.id, 'Saving…' );
        var body = { question_id: q.id }, k;
        for ( k in ans ) body[ k ] = ans[ k ];
        if ( index !== undefined ) body.index = index;

        var p = api( 'POST', '/attempt/' + state.attempt.token + '/answer', body ).then( function ( res ) {
            setSaveText( q.id, 'Answer saved.' );
            if ( res.feedback ) state.feedback[ q.id ] = res.feedback;
            return res;
        } ).catch( function ( e ) {
            setSaveText( q.id, '' );
            throw e;
        } );
        state.pending[ q.id ] = p;
        p.catch( function () {} ).then( function () { if ( state.pending[ q.id ] === p ) delete state.pending[ q.id ]; } );
        return p;
    }

    async function flushPending() {
        var ps = Object.keys( state.pending ).map( function ( k ) { return state.pending[ k ]; } );
        await Promise.all( ps.map( function ( p ) { return p.catch( function () {} ); } ) );
    }

    var debounceTimers = {};
    function wireAutosave( scope, qs, indexFor ) {
        var instant = effectiveFeedback() === 'immediate';
        scope.addEventListener( 'change', function ( ev ) {
            var fs = ev.target.closest( '.aq-fieldset' );
            if ( ! fs ) return;
            var q = qs.filter( function ( x ) { return x.id === parseInt( fs.getAttribute( 'data-qid' ), 10 ); } )[ 0 ];
            if ( ! q ) return;

            // Keep the slider and its number box in step.
            if ( q.type === 'slider' ) {
                var rg = fs.querySelector( '[data-slider]' ), nb = fs.querySelector( '[data-slider-num]' );
                if ( ev.target === rg && nb ) nb.value = rg.value;
                if ( ev.target === nb && rg && nb.value !== '' ) rg.value = nb.value;
                var hint = fs.querySelector( '.aq-hint' ); if ( hint ) hint.remove();
            }
            var ans = readAnswer( q, scope );
            if ( ! ans ) return;
            if ( instant ) { state.answers[ q.id ] = ans; return; } // saved when "Check answer" is pressed
            saveAnswer( q, ans, indexFor ? indexFor( q ) : undefined ).catch( function ( e ) {
                setSaveText( q.id, 'Could not save: ' + e.message );
            } );
        } );
        // Text answers also save while typing, after a pause.
        scope.addEventListener( 'input', function ( ev ) {
            var t = ev.target;
            if ( ! t.hasAttribute( 'data-text' ) || instant ) return;
            var qid = parseInt( t.getAttribute( 'data-text' ), 10 );
            window.clearTimeout( debounceTimers[ qid ] );
            debounceTimers[ qid ] = window.setTimeout( function () { t.dispatchEvent( new Event( 'change', { bubbles: true } ) ); }, 900 );
        } );
    }

    // ---------------------------------------------------------------- single-question mode

    function feedbackHtml( fb ) {
        if ( ! fb ) return '';
        var status;
        if ( fb.pending )      status = 'Your answer will be marked by a person.';
        else if ( fb.is_correct === null ) status = 'Thanks. This was a poll, so there is no right answer.';
        else if ( fb.is_correct ) status = 'Correct. ' + plural( fb.points, 'point', 'points' ) + '.';
        else if ( fb.partial )   status = 'Partly correct. ' + fb.points + ' of ' + fb.max_points + ' points.';
        else                     status = 'Not correct. 0 points.';
        return '<div class="aq-feedback ' + ( fb.is_correct ? 'aq-feedback--ok' : 'aq-feedback--no' ) + '">' +
               '<p><strong>' + esc( status ) + '</strong></p>' +
               ( fb.correct && ! fb.is_correct ? '<p>Correct answer: ' + esc( fb.correct ) + '</p>' : '' ) +
               ( fb.explanation ? '<div class="aq-explain">' + fb.explanation + '</div>' : '' ) +
               '</div>';
    }

    function renderQuestion( resumed ) {
        var qs = questions(), q = qs[ state.index ], total = qs.length;
        var instant = effectiveFeedback() === 'immediate';
        var locked  = !! state.locked[ q.id ];
        var last    = state.index === total - 1;

        var primary;
        if ( instant && ! locked ) primary = '<button type="button" class="aq-btn aq-btn--primary" id="aq-check">Check answer</button>';
        else primary = '<button type="button" class="aq-btn aq-btn--primary" id="aq-next">' + ( last ? 'Review answers' : 'Next question' ) + '</button>';

        show(
            '<div class="aq-card">' +
              ( resumed ? '<p class="aq-resume">Welcome back. Your answers so far were saved.</p>' : '' ) +
              '<p class="aq-quiztitle">' + esc( state.attempt.quiz.title ) + '</p>' +
              '<progress class="aq-progress" max="' + total + '" value="' + ( state.index + 1 ) + '" aria-label="Quiz progress">Question ' + ( state.index + 1 ) + ' of ' + total + '</progress>' +
              '<form class="aq-form" id="aq-qform" novalidate>' +
                questionBlock( q, state.index + 1, total, 'h2', locked ) +
                '<div id="aq-fb">' + ( locked ? ( feedbackHtml( state.feedback[ q.id ] ) || '<p class="aq-hint">You already answered this question.</p>' ) : '' ) + '</div>' +
                '<p class="aq-alert" id="aq-err" role="alert" hidden></p>' +
                '<div class="aq-nav">' +
                  ( state.index > 0 && ! instant ? '<button type="button" class="aq-btn" id="aq-prev">Previous</button>' : '' ) +
                  primary +
                '</div>' +
              '</form>' +
            '</div>'
        );

        var form = document.getElementById( 'aq-qform' );
        form.addEventListener( 'submit', function ( e ) { e.preventDefault(); } );
        wireAutosave( form, [ q ], function () { return state.index; } );

        var next = document.getElementById( 'aq-next' ), prev = document.getElementById( 'aq-prev' ), check = document.getElementById( 'aq-check' );
        if ( prev )  prev.addEventListener( 'click', function () { go( state.index - 1 ); } );
        if ( next )  next.addEventListener( 'click', function () { advance( q ); } );
        if ( check ) check.addEventListener( 'click', function () { checkAnswer( q ); } );
    }

    function showError( msg ) {
        var el = document.getElementById( 'aq-err' );
        if ( ! el ) return;
        el.textContent = msg; el.hidden = false;
    }

    async function go( i ) {
        await flushPending();
        state.index = Math.max( 0, Math.min( questions().length - 1, i ) );
        renderQuestion( false );
        announce( 'Question ' + ( state.index + 1 ) + ' of ' + questions().length );
    }

    async function advance( q ) {
        await flushPending();
        if ( state.index >= questions().length - 1 ) { renderReview(); return; }
        await go( state.index + 1 );
    }

    async function checkAnswer( q ) {
        var form = document.getElementById( 'aq-qform' );
        var ans = readAnswer( q, form );
        var answered = ans && ( ans.choice || ( ans.choices && ans.choices.length ) || ans.value !== undefined || ( ans.text && ans.text.trim() ) );
        if ( ! answered ) { showError( 'Choose or enter an answer first.' ); return; }

        var btn = document.getElementById( 'aq-check' );
        btn.disabled = true; btn.textContent = 'Checking…';
        try {
            await saveAnswer( q, ans, state.index );
            state.locked[ q.id ] = true;
            renderQuestion( false );
            var fb = document.getElementById( 'aq-fb' );
            if ( fb ) { fb.setAttribute( 'tabindex', '-1' ); fb.focus(); }
        } catch ( e ) {
            btn.disabled = false; btn.textContent = 'Check answer';
            showError( e.message );
        }
    }

    // ---------------------------------------------------------------- review & submit

    function renderReview() {
        var qs = questions();
        var unanswered = qs.filter( function ( q ) { return ! hasAnswer( q ); } ).length;
        var items = qs.map( function ( q, i ) {
            var done = hasAnswer( q );
            return '<li><span class="aq-review__q">Question ' + ( i + 1 ) + ': ' + ( done ? 'answered' : '<strong>not answered</strong>' ) + '</span> ' +
                   '<button type="button" class="aq-btn aq-btn--link" data-goto="' + i + '">' + ( done ? 'Change' : 'Answer' ) +
                   '<span class="aq-sr"> question ' + ( i + 1 ) + '</span></button></li>';
        } ).join( '' );

        show(
            '<div class="aq-card">' +
              '<h2 data-focus>Review your answers</h2>' +
              ( unanswered
                  ? '<p class="aq-alert" role="alert">You have not answered ' + plural( unanswered, 'question', 'questions' ) + '. Unanswered questions score 0.</p>'
                  : '<p>You have answered every question.</p>' ) +
              '<ol class="aq-review">' + items + '</ol>' +
              '<p class="aq-alert" id="aq-err" role="alert" hidden></p>' +
              '<div class="aq-nav">' +
                '<button type="button" class="aq-btn" id="aq-back">Back to questions</button>' +
                '<button type="button" class="aq-btn aq-btn--primary" id="aq-submit">Submit quiz</button>' +
              '</div>' +
            '</div>'
        );
        stage.querySelectorAll( '[data-goto]' ).forEach( function ( b ) {
            b.addEventListener( 'click', function () { go( parseInt( b.getAttribute( 'data-goto' ), 10 ) ); } );
        } );
        document.getElementById( 'aq-back' ).addEventListener( 'click', function () { go( questions().length - 1 ); } );
        document.getElementById( 'aq-submit' ).addEventListener( 'click', submitQuiz );
        announce( 'Review your answers.' );
    }

    async function submitQuiz() {
        var btn = document.getElementById( 'aq-submit' ) || document.getElementById( 'aq-page-submit' );
        if ( btn ) { btn.disabled = true; btn.textContent = 'Submitting…'; }
        try {
            await flushPending();
            var payload = await api( 'POST', '/attempt/' + state.attempt.token + '/submit', {} );
            state.attempt = payload;
            renderResults( payload.results, payload );
        } catch ( e ) {
            if ( btn ) { btn.disabled = false; btn.textContent = 'Submit quiz'; }
            showError( e.message );
        }
    }

    // ---------------------------------------------------------------- whole-page mode

    function renderPage( resumed ) {
        var qs = questions(), total = qs.length;
        var blocks = qs.map( function ( q, i ) {
            return '<section class="aq-qblock" aria-labelledby="aq-qh' + q.id + '">' + questionBlock( q, i + 1, total, 'h3', false ) + '</section>';
        } ).join( '' );

        show(
            '<div class="aq-card">' +
              ( resumed ? '<p class="aq-resume">Welcome back. Your answers so far were saved.</p>' : '' ) +
              '<h2 data-focus>' + esc( state.attempt.quiz.title ) + '</h2>' +
              '<p>' + plural( total, 'question', 'questions' ) + '. Your answers save as you go.</p>' +
              '<div id="aq-summary"></div>' +
              '<form class="aq-form" id="aq-pform" novalidate>' + blocks +
                '<p class="aq-alert" id="aq-err" role="alert" hidden></p>' +
                '<div class="aq-nav"><button type="submit" class="aq-btn aq-btn--primary" id="aq-page-submit">Submit quiz</button></div>' +
              '</form>' +
            '</div>'
        );
        var form = document.getElementById( 'aq-pform' );
        wireAutosave( form, qs, null );
        form.addEventListener( 'submit', function ( e ) {
            e.preventDefault();
            var missing = qs.filter( function ( q ) { return ! hasAnswerFromDom( q, form ); } );
            if ( missing.length && ! state.confirmUnanswered ) { pageUnansweredSummary( missing, qs ); return; }
            submitQuiz();
        } );
    }

    function hasAnswerFromDom( q, scope ) {
        var a = readAnswer( q, scope );
        if ( ! a ) return false;
        state.answers[ q.id ] = a;
        return hasAnswer( q );
    }

    function pageUnansweredSummary( missing, qs ) {
        var links = missing.map( function ( q ) {
            return '<li><a href="#aq-qh' + q.id + '" data-jump="' + q.id + '">Question ' + ( qs.indexOf( q ) + 1 ) + '</a></li>';
        } ).join( '' );
        var box = document.getElementById( 'aq-summary' );
        box.innerHTML =
            '<div class="aq-errsum" role="alert" tabindex="-1" id="aq-errsum">' +
              '<h3>You have not answered ' + plural( missing.length, 'question', 'questions' ) + '</h3>' +
              '<ul>' + links + '</ul>' +
              '<p>Unanswered questions score 0.</p>' +
              '<button type="button" class="aq-btn" id="aq-submit-anyway">Submit anyway</button>' +
            '</div>';
        document.getElementById( 'aq-errsum' ).focus();
        box.querySelectorAll( '[data-jump]' ).forEach( function ( a ) {
            a.addEventListener( 'click', function ( e ) {
                e.preventDefault();
                var h = document.getElementById( 'aq-qh' + a.getAttribute( 'data-jump' ) );
                var fs = h && h.nextElementSibling;
                var c = fs && fs.querySelector( 'input, textarea' );
                if ( c ) c.focus(); else if ( h ) { h.setAttribute( 'tabindex', '-1' ); h.focus(); }
            } );
        } );
        document.getElementById( 'aq-submit-anyway' ).addEventListener( 'click', function () {
            state.confirmUnanswered = true; submitQuiz();
        } );
    }

    // ---------------------------------------------------------------- results

    function renderResults( r, payload ) {
        var left = payload.attempts_left;
        var verdict = r.passed ? 'Passed' : 'Not passed';
        var items = '';
        if ( r.questions ) {
            items = '<h3>Your answers</h3><ol class="aq-results">' + r.questions.map( function ( fb ) {
                var status = fb.pending ? 'Waiting to be marked'
                           : fb.is_correct === null ? 'Poll'
                           : fb.is_correct ? 'Correct'
                           : fb.partial ? 'Partly correct' : 'Not correct';
                return '<li class="aq-result">' +
                       '<div class="aq-result__q">' + fb.text + '</div>' +
                       '<p><strong>' + esc( status ) + '</strong>' + ( fb.max_points ? ' (' + fb.points + ' of ' + fb.max_points + ' points)' : '' ) + '</p>' +
                       '<p>Your answer: ' + ( fb.your_answer ? esc( fb.your_answer ) : '<em>no answer</em>' ) + '</p>' +
                       ( fb.correct && fb.is_correct !== true ? '<p>Correct answer: ' + esc( fb.correct ) + '</p>' : '' ) +
                       ( fb.explanation ? '<div class="aq-explain">' + fb.explanation + '</div>' : '' ) +
                       '</li>';
            } ).join( '' ) + '</ol>';
        }
        var again = ( left === null || left > 0 )
            ? '<button type="button" class="aq-btn aq-btn--primary" id="aq-again">Try again</button>'
            : '<p>You have used all your attempts.</p>';

        show(
            '<div class="aq-card">' +
              '<h2 data-focus>Your results</h2>' +
              '<p class="aq-score"><span class="aq-score__n">' + r.score + ' of ' + r.max_score + '</span> <span class="aq-score__p">(' + r.percent + '%)</span></p>' +
              '<p class="aq-verdict ' + ( r.passed ? 'aq-verdict--ok' : 'aq-verdict--no' ) + '"><strong>' + verdict + '.</strong> The pass mark is ' + r.pass_mark + '%.</p>' +
              ( r.needs_review ? '<p class="aq-note">Some answers still need to be marked by a person, so your score may change.</p>' : '' ) +
              items + '<div class="aq-nav">' + again + '</div>' +
            '</div>'
        );
        announce( 'Quiz submitted. You scored ' + r.percent + ' percent. ' + verdict + '.' );

        var btn = document.getElementById( 'aq-again' );
        if ( btn ) btn.addEventListener( 'click', function () {
            store( null ); state.attempt = null;
            api( 'GET', '/quiz/' + QUIZ_ID ).then( function ( info ) { state.info = info; renderStart(); } );
        } );
    }

    boot();
}() );
