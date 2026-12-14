( function () {
    'use strict';
    var cfg = window.A11yQuizAdmin;
    if ( ! cfg ) return;
    var root = document.getElementById( 'aqa-root' );
    var msg  = document.getElementById( 'aqa-msg' );

    function esc( s ) {
        return String( s == null ? '' : s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
    }
    function say( text, isError ) {
        msg.className = 'aqa-msg' + ( isError ? ' is-error' : '' );
        msg.textContent = '';
        setTimeout( function () { msg.textContent = text; }, 40 );
    }
    async function api( method, path, body ) {
        var o = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, 'Accept': 'application/json' } };
        if ( body !== undefined ) { o.headers[ 'Content-Type' ] = 'application/json'; o.body = JSON.stringify( body ); }
        var r = await fetch( cfg.api + path, o ), d = null;
        try { d = await r.json(); } catch ( e ) {}
        if ( ! r.ok ) throw new Error( ( d && d.message ) || 'Request failed.' );
        return d;
    }
    function focusEl( el ) { if ( el ) { el.setAttribute( 'tabindex', '-1' ); el.focus(); } }

    // ============================================================ Quiz Settings
    var quizzes = [];

    async function settingsList() {
        try { quizzes = ( await api( 'GET', '/admin/quizzes' ) ).quizzes; } catch ( e ) { root.innerHTML = '<p>' + esc( e.message ) + '</p>'; return; }
        if ( ! quizzes.length ) {
            root.innerHTML = '<p>No quizzes yet. Create one under <a href="' + esc( cfg.admin + '?page=a11yquiz-quizzes' ) + '">Quizzes</a> first.</p>';
            return;
        }
        var feed = { immediate: 'After each question', after: 'After submitting', never: 'Never' };
        root.innerHTML =
            '<table class="widefat striped aqa-table"><caption class="screen-reader-text">Quizzes and their settings</caption>' +
            '<thead><tr><th scope="col">Quiz</th><th scope="col">Number</th><th scope="col">Questions</th><th scope="col">Who can take it</th><th scope="col">Attempts</th><th scope="col">Pass mark</th><th scope="col">Answers shown</th><th scope="col">Layout</th><th scope="col">Action</th></tr></thead><tbody>' +
            quizzes.map( function ( q ) {
                var s = q.settings;
                return '<tr><th scope="row">' + esc( q.title ) + '</th><td>' + q.id + '</td><td>' + q.question_count + '</td>' +
                    '<td>' + ( s.access === 'login' ? 'Logged-in users' : 'Anyone (name and email)' ) + '</td>' +
                    '<td>' + ( s.attempts_allowed === 0 ? 'Unlimited' : s.attempts_allowed ) + '</td>' +
                    '<td>' + s.pass_mark + '%</td><td>' + feed[ s.feedback ] + '</td>' +
                    '<td>' + ( s.mode === 'page' ? 'One page' : 'One at a time' ) + '</td>' +
                    '<td><button type="button" class="button" data-edit="' + q.id + '">Edit<span class="screen-reader-text"> settings for ' + esc( q.title ) + '</span></button></td></tr>';
            } ).join( '' ) + '</tbody></table><div id="aqa-edit"></div>';
        root.querySelectorAll( '[data-edit]' ).forEach( function ( b ) {
            b.addEventListener( 'click', function () { settingsForm( parseInt( b.getAttribute( 'data-edit' ), 10 ) ); } );
        } );
    }

    function radio( name, val, cur, label, help ) {
        return '<label><input type="radio" name="' + name + '" value="' + val + '"' + ( cur === val ? ' checked' : '' ) + '> ' + esc( label ) + '</label>' +
               ( help ? '<p class="description">' + esc( help ) + '</p>' : '' );
    }

    function settingsForm( id ) {
        var q = quizzes.filter( function ( x ) { return x.id === id; } )[ 0 ], s = q.settings;
        var box = document.getElementById( 'aqa-edit' );
        box.innerHTML =
            '<form class="aqa-form" id="aqa-form" aria-labelledby="aqa-form-h">' +
            '<h2 id="aqa-form-h">Settings for ' + esc( q.title ) + '</h2>' +
            '<fieldset><legend>Who can take it</legend>' +
              radio( 'access', 'open',  s.access, 'Anyone, with their name and email' ) +
              radio( 'access', 'login', s.access, 'Logged-in WordPress users only' ) + '</fieldset>' +
            '<fieldset><legend>Layout</legend>' +
              radio( 'mode', 'single', s.mode, 'One question at a time', 'Shows progress and a review screen before submitting.' ) +
              radio( 'mode', 'page',   s.mode, 'All questions on one page' ) + '</fieldset>' +
            '<fieldset><legend>When people see the answers</legend>' +
              radio( 'feedback', 'immediate', s.feedback, 'After each question', 'Answers lock once checked. Works with one question at a time; on a single page it acts like "After submitting".' ) +
              radio( 'feedback', 'after', s.feedback, 'After submitting' ) +
              radio( 'feedback', 'never', s.feedback, 'Never', 'People only see their score.' ) + '</fieldset>' +
            '<p><label for="aqa-att">Attempts allowed</label><input type="number" id="aqa-att" name="attempts_allowed" min="0" max="99" value="' + s.attempts_allowed + '" aria-describedby="aqa-att-d"><span class="description" id="aqa-att-d">0 means unlimited.</span></p>' +
            '<p><label for="aqa-pass">Pass mark (percent)</label><input type="number" id="aqa-pass" name="pass_mark" min="0" max="100" value="' + s.pass_mark + '"></p>' +
            '<p><label><input type="checkbox" name="shuffle_questions" value="1"' + ( s.shuffle_questions ? ' checked' : '' ) + '> Shuffle the question order for each person</label></p>' +
            '<div class="aqa-actions"><button type="submit" class="button button-primary">Save settings</button>' +
            '<button type="button" class="button" id="aqa-cancel">Cancel</button></div></form>';
        focusEl( document.getElementById( 'aqa-form-h' ) );
        document.getElementById( 'aqa-cancel' ).addEventListener( 'click', function () { box.innerHTML = ''; var b = root.querySelector( '[data-edit="' + id + '"]' ); if ( b ) b.focus(); } );
        document.getElementById( 'aqa-form' ).addEventListener( 'submit', async function ( e ) {
            e.preventDefault();
            var f = e.target;
            var body = {
                access: f.access.value, mode: f.mode.value, feedback: f.feedback.value,
                attempts_allowed: parseInt( f.attempts_allowed.value, 10 ) || 0,
                pass_mark: Math.max( 0, Math.min( 100, parseInt( f.pass_mark.value, 10 ) || 0 ) ),
                shuffle_questions: f.shuffle_questions.checked ? 1 : 0
            };
            try {
                await api( 'POST', '/admin/settings/' + id, body );
                say( 'Settings saved for ' + q.title + '.' );
                await settingsList();
                var b = root.querySelector( '[data-edit="' + id + '"]' ); if ( b ) b.focus();
            } catch ( err ) { say( err.message, true ); }
        } );
    }

    // ============================================================ Results
    var filter = { quiz_id: '', status: '', review: '', page: 1 };

    async function resultsList() {
        if ( ! quizzes.length ) { try { quizzes = ( await api( 'GET', '/admin/quizzes' ) ).quizzes; } catch ( e ) {} }
        var qs = '?page=' + filter.page + ( filter.quiz_id ? '&quiz_id=' + filter.quiz_id : '' ) + ( filter.status ? '&status=' + filter.status : '' ) + ( filter.review ? '&review=1' : '' );
        var data;
        try { data = await api( 'GET', '/admin/attempts' + qs ); } catch ( e ) { root.innerHTML = '<p>' + esc( e.message ) + '</p>'; return; }

        var pages = Math.max( 1, Math.ceil( data.total / data.per_page ) );
        root.innerHTML =
            '<form class="aqa-filters" id="aqa-filter">' +
              '<div><label for="aqa-fq">Quiz</label><select id="aqa-fq"><option value="">All quizzes</option>' +
                quizzes.map( function ( q ) { return '<option value="' + q.id + '"' + ( String( q.id ) === String( filter.quiz_id ) ? ' selected' : '' ) + '>' + esc( q.title ) + '</option>'; } ).join( '' ) + '</select></div>' +
              '<div><label for="aqa-fs">Status</label><select id="aqa-fs"><option value="">Any</option><option value="submitted"' + ( filter.status === 'submitted' ? ' selected' : '' ) + '>Submitted</option><option value="in_progress"' + ( filter.status === 'in_progress' ? ' selected' : '' ) + '>In progress</option></select></div>' +
              '<div><label><input type="checkbox" id="aqa-fr"' + ( filter.review ? ' checked' : '' ) + '> Needs marking only</label></div>' +
              '<div><button type="submit" class="button">Apply filters</button> <button type="button" class="button" id="aqa-export">Download CSV</button></div>' +
            '</form>' +
            '<p>' + data.total + ( data.total === 1 ? ' attempt' : ' attempts' ) + '.</p>' +
            ( data.attempts.length
              ? '<table class="widefat striped aqa-table"><caption class="screen-reader-text">Quiz attempts</caption><thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Quiz</th><th scope="col">Status</th><th scope="col">Score</th><th scope="col">Result</th><th scope="col">Date</th><th scope="col">Actions</th></tr></thead><tbody>' +
                data.attempts.map( function ( a ) {
                    return '<tr><th scope="row">' + esc( a.name ) + '</th><td>' + esc( a.email ) + '</td><td>' + esc( a.quiz_title ) + '</td>' +
                      '<td>' + ( a.status === 'submitted' ? 'Submitted' : 'In progress' ) + ( a.needs_review ? ' <span class="aqa-flag">Needs marking</span>' : '' ) + '</td>' +
                      '<td>' + ( a.status === 'submitted' ? a.score + ' of ' + a.max_score + ' (' + a.percent + '%)' : '—' ) + '</td>' +
                      '<td>' + ( a.status === 'submitted' ? ( a.passed ? 'Passed' : 'Not passed' ) : '—' ) + '</td>' +
                      '<td>' + esc( a.submitted_at || a.started_at ) + '</td>' +
                      '<td><button type="button" class="button" data-view="' + a.id + '">View<span class="screen-reader-text"> attempt by ' + esc( a.name ) + '</span></button> ' +
                      '<button type="button" class="button" data-del="' + a.id + '" data-name="' + esc( a.name ) + '">Delete<span class="screen-reader-text"> attempt by ' + esc( a.name ) + '</span></button></td></tr>';
                } ).join( '' ) + '</tbody></table>'
              : '<p>No attempts match.</p>' ) +
            '<nav class="aqa-pager" aria-label="Pagination"><button type="button" class="button" id="aqa-prev"' + ( filter.page <= 1 ? ' disabled' : '' ) + '>Previous</button>' +
            '<span>Page ' + data.page + ' of ' + pages + '</span><button type="button" class="button" id="aqa-next"' + ( filter.page >= pages ? ' disabled' : '' ) + '>Next</button></nav>' +
            '<div id="aqa-detail"></div>';

        document.getElementById( 'aqa-filter' ).addEventListener( 'submit', function ( e ) {
            e.preventDefault();
            filter.quiz_id = document.getElementById( 'aqa-fq' ).value;
            filter.status  = document.getElementById( 'aqa-fs' ).value;
            filter.review  = document.getElementById( 'aqa-fr' ).checked ? 1 : '';
            filter.page = 1;
            resultsList().then( function () { say( 'Filters applied.' ); } );
        } );
        document.getElementById( 'aqa-export' ).addEventListener( 'click', exportCsv );
        document.getElementById( 'aqa-prev' ).addEventListener( 'click', function () { filter.page--; resultsList(); } );
        document.getElementById( 'aqa-next' ).addEventListener( 'click', function () { filter.page++; resultsList(); } );
        root.querySelectorAll( '[data-view]' ).forEach( function ( b ) { b.addEventListener( 'click', function () { viewAttempt( b.getAttribute( 'data-view' ) ); } ); } );
        root.querySelectorAll( '[data-del]' ).forEach( function ( b ) {
            b.addEventListener( 'click', async function () {
                if ( ! window.confirm( 'Delete the attempt by ' + b.getAttribute( 'data-name' ) + '? This cannot be undone.' ) ) return;
                try { await api( 'DELETE', '/admin/attempt/' + b.getAttribute( 'data-del' ) ); await resultsList(); say( 'Attempt deleted.' ); } catch ( e ) { say( e.message, true ); }
            } );
        } );
    }

    async function exportCsv() {
        try {
            var d = await api( 'GET', '/admin/export' + ( filter.quiz_id ? '?quiz_id=' + filter.quiz_id : '' ) );
            var blob = new Blob( [ '﻿' + d.csv ], { type: 'text/csv;charset=utf-8' } );
            var a = document.createElement( 'a' );
            a.href = URL.createObjectURL( blob ); a.download = d.filename;
            document.body.appendChild( a ); a.click(); a.remove();
            say( 'Results downloaded.' );
        } catch ( e ) { say( e.message, true ); }
    }

    async function viewAttempt( id ) {
        var box = document.getElementById( 'aqa-detail' ), d;
        try { d = await api( 'GET', '/admin/attempt/' + id ); } catch ( e ) { say( e.message, true ); return; }
        var a = d.attempt;
        box.innerHTML =
            '<section class="aqa-form" aria-labelledby="aqa-dh"><h2 id="aqa-dh">' + esc( a.name ) + ' — ' + esc( a.quiz_title ) + '</h2>' +
            '<p>' + ( a.status === 'submitted' ? 'Score ' + a.score + ' of ' + a.max_score + ' (' + a.percent + '%). ' + ( a.passed ? 'Passed.' : 'Not passed.' ) : 'Still in progress.' ) + '</p>' +
            '<table class="widefat striped aqa-table"><caption class="screen-reader-text">Answers for this attempt</caption><thead><tr><th scope="col">Question</th><th scope="col">Their answer</th><th scope="col">Correct answer</th><th scope="col">Points</th></tr></thead><tbody>' +
            d.responses.map( function ( r ) {
                var pts;
                if ( ! r.answered ) pts = 'Not answered';
                else if ( r.max_points === 0 ) pts = 'Poll';
                else pts = '<label class="screen-reader-text" for="aqa-p' + r.response_id + '">Points for this question, out of ' + r.max_points + '</label>' +
                           '<input type="number" id="aqa-p' + r.response_id + '" min="0" max="' + r.max_points + '" value="' + r.points + '" style="width:5em"> of ' + r.max_points + ' ' +
                           '<button type="button" class="button" data-save="' + r.response_id + '">Save<span class="screen-reader-text"> points for this question</span></button>' +
                           ( r.pending ? ' <span class="aqa-flag">Needs marking</span>' : '' ) + ( r.overridden ? ' (marked by hand)' : '' );
                return '<tr><th scope="row">' + esc( r.text ) + '</th><td>' + esc( r.your_answer || '' ) + '</td><td>' + esc( r.correct || '' ) + '</td><td>' + pts + '</td></tr>';
            } ).join( '' ) + '</tbody></table>' +
            '<div class="aqa-actions"><button type="button" class="button" id="aqa-close">Close</button></div></section>';
        focusEl( document.getElementById( 'aqa-dh' ) );
        document.getElementById( 'aqa-close' ).addEventListener( 'click', function () { box.innerHTML = ''; var b = root.querySelector( '[data-view="' + id + '"]' ); if ( b ) b.focus(); } );
        box.querySelectorAll( '[data-save]' ).forEach( function ( b ) {
            b.addEventListener( 'click', async function () {
                var rid = b.getAttribute( 'data-save' ), v = document.getElementById( 'aqa-p' + rid ).value;
                try {
                    await api( 'POST', '/admin/response/' + rid + '/override', { points: parseInt( v, 10 ) || 0 } );
                    say( 'Points saved. The score has been updated.' );
                    await resultsList(); await viewAttempt( id );
                } catch ( e ) { say( e.message, true ); }
            } );
        } );
    }

    if ( cfg.screen === 'settings' ) settingsList(); else resultsList();
}() );
