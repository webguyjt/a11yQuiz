/**
 * SOC Hub — Question library admin (question pool, quizzes, content pages, categories)
 */
( function () {
    'use strict';

    var API   = (window.SOCHub && window.SOCHub.api)          || '/wp-json/soc/v1';
    var NONCE = (window.SOCHub && window.SOCHub.nonce)        || '';
    var PAGE  = (window.SOCHub && window.SOCHub.current_page) || '';

    // -------------------------------------------------------------------------
    // Shared utilities
    // -------------------------------------------------------------------------
    async function hFetch( url, options ) {
        options = options || {};
        // Append nonce as query param fallback for hosts that strip custom headers
        var separator = url.indexOf('?') === -1 ? '?' : '&';
        var fetchUrl  = url + separator + '_wpnonce=' + encodeURIComponent(NONCE);
        var res = await fetch( fetchUrl, Object.assign( {
            headers    : { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-WP-Nonce': NONCE },
            credentials: 'same-origin',
        }, options ) );
        var json = await res.json();
        if ( ! res.ok ) throw new Error( json.message || 'Request failed (' + res.status + ')' );
        return json;
    }

    function escH( s ) {
        return String( s || '' )
            .replace( /&/g, '&amp;' ).replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
    }

    var noticeTimer;
    function showNotice( msg, type ) {
        var el = document.getElementById( 'trivia-notice' );
        if ( ! el ) return;
        el.textContent   = msg;
        el.className     = 'trivia-host-notice trivia-host-notice--' + ( type || 'info' );
        el.style.display = 'block';
        clearTimeout( noticeTimer );
        noticeTimer = setTimeout( function () { el.style.display = 'none'; }, 4000 );
    }

    // =========================================================================
    // MODULE: Questions
    // =========================================================================
    function initQuestions() {
        var allQuestions  = [];
        var allCategories = [];
        var parsedImportRows = [];

        var DIFF_LABELS = {
            very_easy:'Very Easy', easy:'Easy', medium:'Medium',
            hard:'Hard', very_hard:'Very Hard'
        };
        var DIFF_COLORS = {
            very_easy:'#ecfdf5', easy:'#d1fae5', medium:'#fef9c3',
            hard:'#fee2e2', very_hard:'#fce7f3'
        };
        var DIFF_TEXT = {
            very_easy:'#065f46', easy:'#065f46', medium:'#713f12',
            hard:'#991b1b', very_hard:'#9d174d'
        };

        function getFilters() {
            return {
                tag         : (document.getElementById('trivia-q-tag-filter')||{}).value||'',
                difficulty  : (document.getElementById('trivia-q-diff-filter')||{}).value||'',
                category_id : (document.getElementById('trivia-q-cat-filter')||{}).value||'',
            };
        }

        async function loadQuestions() {
            var f = getFilters();
            var params = [];
            if (f.tag)         params.push('tag='+encodeURIComponent(f.tag));
            if (f.difficulty)  params.push('difficulty='+encodeURIComponent(f.difficulty));
            if (f.category_id) params.push('category_id='+encodeURIComponent(f.category_id));
            var qs = params.length ? '?' + params.join('&') : '';
            try {
                var data = await hFetch(API + '/host/questions' + qs);
                allQuestions = data.questions || [];
                renderQuestionList(allQuestions);
                loadTagsInto('trivia-q-tag-filter');
                loadCategoriesIntoFilters();
            } catch(e) { showNotice(e.message,'error'); }
        }

        async function loadTagsInto(selId) {
            try {
                var data = await hFetch(API+'/host/question-tags');
                var sel  = document.getElementById(selId);
                if (!sel) return;
                var cur  = sel.value;
                sel.innerHTML = '<option value="">All tags</option>' +
                    (data.tags||[]).map(function(t){
                        return '<option value="'+escH(t)+'"'+(t===cur?' selected':'')+'>'+escH(t)+'</option>';
                    }).join('');
            } catch(e) {}
        }

        async function loadCategoriesIntoFilters() {
            try {
                var data = await hFetch(API+'/host/categories');
                allCategories = data.categories || [];
                // Filter select
                var sel = document.getElementById('trivia-q-cat-filter');
                if (sel) {
                    var cur = sel.value;
                    sel.innerHTML = '<option value="">All categories</option>' +
                        allCategories.map(function(c){
                            return '<option value="'+c.id+'"'+(String(c.id)===cur?' selected':'')+'>'+escH(c.name)+'</option>';
                        }).join('');
                }
                // Form select
                var fsel = document.getElementById('trivia-q-category');
                if (fsel) {
                    var fcur = fsel.value;
                    fsel.innerHTML = '<option value="">— none —</option>' +
                        allCategories.map(function(c){
                            return '<option value="'+c.id+'"'+(String(c.id)===fcur?' selected':'')+'>'+escH(c.name)+'</option>';
                        }).join('');
                }
            } catch(e) {}
        }

        function diffBadge(diff) {
            if (!diff) return '';
            var label = DIFF_LABELS[diff] || diff;
            var bg    = DIFF_COLORS[diff] || '#f3f4f6';
            var color = DIFF_TEXT[diff]   || '#374151';
            return '<span class="trivia-tag-pill" style="background:'+bg+';color:'+color+';border-color:'+color+'40;">'+escH(label)+'</span>';
        }

        function renderQuestionList(questions) {
            var el = document.getElementById('trivia-q-list');
            if (!el) return;
            if (!questions.length) { el.innerHTML='<p class="trivia-host-empty">No questions yet.</p>'; return; }
            var html = '<table class="widefat striped"><thead><tr>' +
                '<th>Question</th><th>Difficulty</th><th>Category</th><th>Pts</th><th>Tags</th><th>Expl.</th><th></th>' +
                '</tr></thead><tbody>' +
                questions.map(function(q){
                    var tags = (q.tags||'').split(',').map(function(t){return t.trim();}).filter(Boolean);
                    var tagHtml = tags.map(function(t){
                        return '<span class="trivia-tag-pill'+(t==='tiebreaker'?' trivia-tag-pill--tiebreaker':'')+'">' + escH(t) + '</span>';
                    }).join('');
                    return '<tr data-id="'+q.id+'">' +
                        '<td class="trivia-col-q-text">'+escH(q.question_text)+'</td>' +
                        '<td>'+diffBadge(q.difficulty)+'</td>' +
                        '<td style="font-size:.8rem;color:#50575e;">'+(q.category_name?escH(q.category_name):'—')+'</td>' +
                        '<td>'+q.points+'</td>' +
                        '<td class="trivia-col-tags">'+(tagHtml||'—')+'</td>' +
                        '<td>'+(q.has_explanation==1?'✓':'—')+'</td>' +
                        '<td class="trivia-col-actions">' +
                        '<button class="button button-small trivia-q-edit-btn" data-id="'+q.id+'">Edit</button> ' +
                        '<button class="button button-small trivia-q-del-btn" data-id="'+q.id+'">Delete</button>' +
                        '</td></tr>';
                }).join('') + '</tbody></table>';
            el.innerHTML = html;
            el.querySelectorAll('.trivia-q-edit-btn').forEach(function(btn){
                btn.addEventListener('click',function(){ populateQForm(btn.dataset.id); });
            });
            el.querySelectorAll('.trivia-q-del-btn').forEach(function(btn){
                btn.addEventListener('click',function(){ deleteQuestion(btn.dataset.id); });
            });
        }

        function populateQForm(id) {
            var q = allQuestions.find(function(q){ return String(q.id)===String(id); });
            if (!q) return;
            document.getElementById('trivia-q-id').value         = q.id;
            document.getElementById('trivia-q-text').value       = q.question_text;
            document.getElementById('trivia-q-a').value          = q.option_a;
            document.getElementById('trivia-q-b').value          = q.option_b;
            document.getElementById('trivia-q-c').value          = q.option_c || '';
            document.getElementById('trivia-q-d').value          = q.option_d || '';
            document.getElementById('trivia-q-correct').value    = q.correct_option;
            document.getElementById('trivia-q-points').value     = q.points;
            document.getElementById('trivia-q-timer').value      = q.timer_seconds;
            document.getElementById('trivia-q-tags').value       = q.tags || '';
            document.getElementById('trivia-q-explanation').value= q.explanation || '';
            var diffSel = document.getElementById('trivia-q-difficulty');
            if (diffSel) diffSel.value = q.difficulty || '';
            var catSel  = document.getElementById('trivia-q-category');
            if (catSel)  catSel.value  = q.category_id || '';
            // Type
            var typeSel2 = document.getElementById('trivia-q-type');
            if (typeSel2) { typeSel2.value = q.question_type || 'multiple_choice'; applyTypeUI(typeSel2.value); }
            // Parse meta
            var meta = {};
            try { if (q.question_meta) meta = JSON.parse(q.question_meta); } catch(e) {}
            // Multi-select correct options
            ['a','b','c','d'].forEach(function(l){
                var cb = document.getElementById('trivia-q-correct-'+l);
                if (cb) cb.checked = meta.correct_options && meta.correct_options.includes(l);
            });
            var mscoring = document.getElementById('trivia-q-multi-scoring');
            if (mscoring) mscoring.value = meta.scoring || 'all_or_nothing';
            // Text answer
            var ctxt = document.getElementById('trivia-q-correct-text');
            if (ctxt) ctxt.value = meta.correct_text || '';
            var ccase = document.getElementById('trivia-q-case-sensitive');
            if (ccase) ccase.checked = !!meta.case_sensitive;
            // Slider
            if (meta.min !== undefined) {
                var fields = {min:'trivia-q-slider-min',max:'trivia-q-slider-max',step:'trivia-q-slider-step',correct:'trivia-q-slider-correct',tolerance:'trivia-q-slider-tolerance'};
                Object.keys(fields).forEach(function(k){ var el=document.getElementById(fields[k]); if(el) el.value=meta[k]||0; });
            }
            // Poll chart
            var pollChart = document.getElementById('trivia-q-poll-chart');
            if (pollChart) pollChart.value = meta.chart_type || 'bar';
            var hasExp  = document.getElementById('trivia-q-has-explanation');
            var expWrap = document.getElementById('trivia-q-explanation-wrap');
            if (hasExp) {
                hasExp.checked = (q.has_explanation==1);
                if (expWrap) expWrap.style.display = hasExp.checked ? '' : 'none';
            }
            document.getElementById('trivia-q-form-title').textContent = 'Edit question';
            document.getElementById('trivia-q-cancel-btn').style.display = 'inline-block';
            document.getElementById('trivia-q-form').scrollIntoView({behavior:'smooth'});
            document.getElementById('trivia-q-text').focus();
            updateCorrectLabels();
        }

        function resetQForm() {
            var form = document.getElementById('trivia-q-form');
            if (form) form.reset();
            document.getElementById('trivia-q-id').value = '';
            var expWrap = document.getElementById('trivia-q-explanation-wrap');
            if (expWrap) expWrap.style.display = 'none';
            document.getElementById('trivia-q-form-title').textContent = 'Add question';
            document.getElementById('trivia-q-cancel-btn').style.display = 'none';
            updateCorrectLabels();
        }

        function updateCorrectLabels() {
            var correct = (document.getElementById('trivia-q-correct')||{}).value;
            ['a','b','c','d'].forEach(function(l){
                var lbl = document.querySelector('label[for="trivia-q-'+l+'"]');
                if (lbl) lbl.classList.toggle('trivia-correct-label', l===correct);
            });
        }

        async function deleteQuestion(id) {
            var q = allQuestions.find(function(q){ return String(q.id)===String(id); });
            if (!confirm('Delete question?\n"'+(q?q.question_text:id)+'"')) return;
            try {
                await hFetch(API+'/host/question/'+id,{method:'DELETE'});
                showNotice('Question deleted.','success');
                loadQuestions();
            } catch(e) { showNotice(e.message,'error'); }
        }

        // ---- Question form submit ----
        var form = document.getElementById('trivia-q-form');
        if (form) {
            form.addEventListener('submit', async function(e){
                e.preventDefault();
                var btn = document.getElementById('trivia-q-save-btn');
                btn.disabled=true; btn.textContent='Saving…';
                var id = document.getElementById('trivia-q-id').value;
                var catSel  = document.getElementById('trivia-q-category');
                var diffSel = document.getElementById('trivia-q-difficulty');
                var qtype = (document.getElementById('trivia-q-type')||{}).value || 'multiple_choice';
                var multiCorrect = ['a','b','c','d'].filter(function(l){
                    var cb = document.getElementById('trivia-q-correct-'+l);
                    return cb && cb.checked;
                });
                var payload = {
                    id              : id || null,
                    question_text   : document.getElementById('trivia-q-text').value.trim(),
                    option_a        : document.getElementById('trivia-q-a').value.trim(),
                    option_b        : document.getElementById('trivia-q-b').value.trim(),
                    option_c        : document.getElementById('trivia-q-c').value.trim(),
                    option_d        : document.getElementById('trivia-q-d').value.trim(),
                    correct_option  : document.getElementById('trivia-q-correct').value,
                    points          : parseInt(document.getElementById('trivia-q-points').value,10)||10,
                    timer_seconds   : parseInt(document.getElementById('trivia-q-timer').value,10)||30,
                    tags            : document.getElementById('trivia-q-tags').value.trim(),
                    difficulty      : diffSel ? diffSel.value : '',
                    category_id     : catSel && catSel.value ? parseInt(catSel.value,10) : null,
                    has_explanation : document.getElementById('trivia-q-has-explanation').checked ? 1 : 0,
                    explanation     : document.getElementById('trivia-q-explanation').value.trim(),
                    question_type   : qtype,
                    // Multi-select
                    multi_scoring   : (document.getElementById('trivia-q-multi-scoring')||{}).value,
                    // Add correct_a/b/c/d flags for multi_select
                    correct_a       : multiCorrect.includes('a') ? 1 : 0,
                    correct_b       : multiCorrect.includes('b') ? 1 : 0,
                    correct_c       : multiCorrect.includes('c') ? 1 : 0,
                    correct_d       : multiCorrect.includes('d') ? 1 : 0,
                    // Text answer
                    correct_text    : (document.getElementById('trivia-q-correct-text')||{}).value||'',
                    case_sensitive  : (document.getElementById('trivia-q-case-sensitive')||{}).checked ? 1 : 0,
                    // Slider
                    slider_min      : parseFloat((document.getElementById('trivia-q-slider-min')||{}).value)||0,
                    slider_max      : parseFloat((document.getElementById('trivia-q-slider-max')||{}).value)||100,
                    slider_step     : parseFloat((document.getElementById('trivia-q-slider-step')||{}).value)||1,
                    slider_correct  : parseFloat((document.getElementById('trivia-q-slider-correct')||{}).value)||50,
                    slider_tolerance: parseFloat((document.getElementById('trivia-q-slider-tolerance')||{}).value)||5,
                    // Poll
                    poll_chart      : (document.getElementById('trivia-q-poll-chart')||{}).value||'bar',
                };
                try {
                    await hFetch(API+'/host/question',{method:'POST',body:JSON.stringify(payload)});
                    showNotice('Question saved.','success');
                    resetQForm();
                    loadQuestions();
                } catch(err) { showNotice(err.message,'error'); }
                finally { btn.disabled=false; btn.textContent='Save question'; }
            });
        }

        var cancelBtn = document.getElementById('trivia-q-cancel-btn');
        if (cancelBtn) cancelBtn.addEventListener('click', resetQForm);
        var correctSel = document.getElementById('trivia-q-correct');
        if (correctSel) correctSel.addEventListener('change', updateCorrectLabels);
        var hasExpCb = document.getElementById('trivia-q-has-explanation');
        var expWrap  = document.getElementById('trivia-q-explanation-wrap');
        if (hasExpCb && expWrap) {
            hasExpCb.addEventListener('change',function(){ expWrap.style.display=hasExpCb.checked?'':'none'; });
        }

        // ---- Filters ----
        ['trivia-q-tag-filter','trivia-q-diff-filter','trivia-q-cat-filter'].forEach(function(id){
            var el = document.getElementById(id);
            if (el) el.addEventListener('change', loadQuestions);
        });

        // ---- Question type switcher ----
        var TYPE_USES_OPTIONS   = ['multiple_choice','true_false','multi_select','poll'];
        var TYPE_USES_CORRECT   = ['multiple_choice','true_false'];
        var TYPE_USES_MULTISEL  = ['multi_select'];
        var TYPE_USES_TEXT_ANS  = ['short_answer','long_answer'];
        var TYPE_USES_SLIDER    = ['slider'];
        var TYPE_USES_POLL      = ['poll'];
        var TYPE_NO_TIMER       = ['short_answer','long_answer'];

        function applyTypeUI(type) {
            var optWrap      = document.querySelector('.trivia-host-field--full .trivia-options-grid');
            var optSection   = optWrap ? optWrap.closest('.trivia-host-field') : null;
            var correctWrap  = document.getElementById('trivia-q-correct-wrap');
            var multiWrap    = document.getElementById('trivia-q-multiselect-wrap');
            var textAnsWrap  = document.getElementById('trivia-q-text-answer-wrap');
            var sliderWrap   = document.getElementById('trivia-q-slider-wrap');
            var pollWrap     = document.getElementById('trivia-q-poll-wrap');
            var timerField   = document.getElementById('trivia-q-timer');
            var timerLabel   = timerField ? timerField.closest('.trivia-host-field') : null;
            var ptsField     = document.getElementById('trivia-q-points');
            var ptsLabel     = ptsField ? ptsField.closest('.trivia-host-field') : null;

            if (optSection)  optSection.style.display  = TYPE_USES_OPTIONS.includes(type)  ? '' : 'none';
            if (correctWrap) correctWrap.style.display  = TYPE_USES_CORRECT.includes(type)  ? '' : 'none';
            if (multiWrap)   multiWrap.style.display    = TYPE_USES_MULTISEL.includes(type) ? '' : 'none';
            if (textAnsWrap) textAnsWrap.style.display  = TYPE_USES_TEXT_ANS.includes(type) ? '' : 'none';
            if (sliderWrap)  sliderWrap.style.display   = TYPE_USES_SLIDER.includes(type)   ? '' : 'none';
            if (pollWrap)    pollWrap.style.display      = TYPE_USES_POLL.includes(type)     ? '' : 'none';
            // Polls have no score
            if (ptsLabel)    ptsLabel.style.display     = (type === 'poll')                  ? 'none' : '';
            // True/false: lock options A=True B=False, hide C/D
            if (type === 'true_false') {
                var ia = document.getElementById('trivia-q-a');
                var ib = document.getElementById('trivia-q-b');
                var ic = document.getElementById('trivia-q-c');
                var id = document.getElementById('trivia-q-d');
                if (ia) { ia.value = 'True';  ia.readOnly = true; }
                if (ib) { ib.value = 'False'; ib.readOnly = true; }
                if (ic && ic.closest('.trivia-host-field')) ic.closest('.trivia-host-field').style.display = 'none';
                if (id && id.closest('.trivia-host-field')) id.closest('.trivia-host-field').style.display = 'none';
            } else {
                ['a','b','c','d'].forEach(function(l){
                    var inp = document.getElementById('trivia-q-'+l);
                    if (inp) { inp.readOnly = false; }
                    var wrap = inp ? inp.closest('.trivia-host-field') : null;
                    if (wrap) wrap.style.display = '';
                });
            }
        }

        var typeSel = document.getElementById('trivia-q-type');
        if (typeSel) {
            typeSel.addEventListener('change', function(){ applyTypeUI(typeSel.value); });
            applyTypeUI(typeSel.value);
        }

        // ---- Import ----
        var importFile      = document.getElementById('trivia-import-file');
        var importPreviewBtn= document.getElementById('trivia-import-preview-btn');
        var importCommitBtn = document.getElementById('trivia-import-commit-btn');
        var importPreview   = document.getElementById('trivia-import-preview');
        var importTbody     = document.getElementById('trivia-import-tbody');
        var importSummary   = document.getElementById('trivia-import-summary');

        var DIFF_IMPORT_MAP = {
            'very easy':'very_easy','very_easy':'very_easy',
            'easy':'easy','medium':'medium','hard':'hard',
            'very hard':'very_hard','very_hard':'very_hard'
        };

        function parseCSVLine(line) {
            var result = [], cur = '', inQuote = false;
            for (var i=0;i<line.length;i++) {
                var ch = line[i];
                if (ch==='"') { inQuote=!inQuote; }
                else if (ch===',' && !inQuote) { result.push(cur.trim()); cur=''; }
                else { cur+=ch; }
            }
            result.push(cur.trim());
            return result;
        }

        function parseCSVText(text) {
            var lines = text.replace(/\r\n/g,'\n').replace(/\r/g,'\n').split('\n');
            var rows  = lines.filter(function(l){return l.trim();}).map(parseCSVLine);
            return rows;
        }

        function normaliseHeaders(row) {
            var MAP = {
                question:'question_text', question_text:'question_text',
                'option a':'option_a', option_a:'option_a', a:'option_a',
                'option b':'option_b', option_b:'option_b', b:'option_b',
                'option c':'option_c', option_c:'option_c', c:'option_c',
                'option d':'option_d', option_d:'option_d', d:'option_d',
                correct:'correct_option', correct_option:'correct_option', answer:'correct_option',
                points:'points', score:'points',
                timer:'timer_seconds', timer_seconds:'timer_seconds', time:'timer_seconds',
                difficulty:'difficulty', level:'difficulty',
                category:'category', topic:'category',
                tags:'tags', tag:'tags',
                explanation:'explanation', explain:'explanation',
            };
            return row.map(function(h){
                var k = h.toLowerCase().trim().replace(/[-\s]+/g,'_');
                return MAP[k] || k;
            });
        }

        function buildPreviewRows(rawRows) {
            if (!rawRows.length) return [];
            var headers = normaliseHeaders(rawRows[0]);
            var rows = [];
            rawRows.slice(1).forEach(function(vals){
                if (!vals.filter(Boolean).length) return;
                while (vals.length < headers.length) vals.push('');
                var row = {};
                headers.forEach(function(h,i){ row[h]=vals[i]||''; });
                // Normalise difficulty
                if (row.difficulty) {
                    row.difficulty = DIFF_IMPORT_MAP[row.difficulty.toLowerCase().trim()] || row.difficulty;
                }
                // Defaults
                if (!row.points)        row.points        = '10';
                if (!row.timer_seconds) row.timer_seconds = '30';
                if (!row.correct_option) row.correct_option = 'a';
                // Validate
                var errors = [];
                if (!row.question_text) errors.push('missing question');
                if (!row.option_a)      errors.push('missing option A');
                if (!row.option_b)      errors.push('missing option B');
                if (!['a','b','c','d'].includes((row.correct_option||'').toLowerCase())) errors.push('correct must be a/b/c/d');
                row._valid  = errors.length === 0;
                row._errors = errors;
                rows.push(row);
            });
            return rows;
        }

        if (importPreviewBtn) {
            importPreviewBtn.addEventListener('click', function(){
                var file = importFile && importFile.files[0];
                if (!file) { showNotice('Select a file first.','error'); return; }
                var ext = file.name.split('.').pop().toLowerCase();
                if (ext !== 'csv') {
                    showNotice('XLSX preview is handled server-side. Use CSV for in-browser preview, or click Import directly for XLSX.','info');
                    // For XLSX, skip preview and go straight to server parse
                    previewXLSX(file); return;
                }
                var reader = new FileReader();
                reader.onload = function(ev){
                    var rawRows = parseCSVText(ev.target.result);
                    parsedImportRows = buildPreviewRows(rawRows);
                    renderImportPreview(parsedImportRows);
                };
                reader.readAsText(file);
            });
        }

        function previewXLSX(file) {
            // Upload to server for parsing, get back rows
            var fd = new FormData();
            fd.append('file', file);
            // Use WP AJAX for file upload
            var sep = SOCHub && SOCHub.ajaxurl ? SOCHub.ajaxurl : '/wp-admin/admin-ajax.php';
            fetch(sep + '?action=soc_parse_import&_wpnonce='+encodeURIComponent(NONCE), {
                method:'POST', credentials:'same-origin', body:fd
            }).then(function(r){return r.json();}).then(function(data){
                if (data.rows) {
                    parsedImportRows = data.rows.map(function(row){
                        row._valid = !row._errors || !row._errors.length;
                        row._errors = row._errors || [];
                        return row;
                    });
                    renderImportPreview(parsedImportRows);
                } else {
                    showNotice(data.message || 'Could not parse file.','error');
                }
            }).catch(function(){ showNotice('File upload failed.','error'); });
        }

        function renderImportPreview(rows) {
            if (!importTbody || !importPreview) return;
            var valid   = rows.filter(function(r){return r._valid;}).length;
            var invalid = rows.length - valid;
            if (importSummary) importSummary.textContent = valid+' valid, '+invalid+' with errors';
            importTbody.innerHTML = rows.map(function(r,i){
                var statusCls = r._valid ? 'color:#065f46;' : 'color:#991b1b;';
                var status    = r._valid ? '✓' : '✗ '+r._errors.join('; ');
                return '<tr style="'+(r._valid?'':'opacity:.6;')+'">' +
                    '<td>'+(i+2)+'</td>' +
                    '<td class="trivia-col-q-text">'+escH(r.question_text||'')+'</td>' +
                    '<td>'+escH(r.option_a||'')+'</td>' +
                    '<td>'+escH(r.option_b||'')+'</td>' +
                    '<td>'+escH((r.correct_option||'').toUpperCase())+'</td>' +
                    '<td>'+escH(r.points||'10')+'</td>' +
                    '<td>'+escH(r.difficulty||'')+'</td>' +
                    '<td>'+escH(r.category||r.category_id||'')+'</td>' +
                    '<td style="'+statusCls+'font-size:.8rem;">'+escH(status)+'</td>' +
                    '</tr>';
            }).join('');
            importPreview.style.display = '';
        }

        if (importCommitBtn) {
            importCommitBtn.addEventListener('click', async function(){
                var validRows = parsedImportRows.filter(function(r){return r._valid;});
                if (!validRows.length) { showNotice('No valid rows to import.','error'); return; }
                // Strip internal keys before sending
                var clean = validRows.map(function(r){
                    var c = Object.assign({},r);
                    delete c._valid; delete c._errors; delete c.category;
                    return c;
                });
                importCommitBtn.disabled=true; importCommitBtn.textContent='Importing…';
                try {
                    var result = await hFetch(API+'/host/questions/import',{method:'POST',body:JSON.stringify({rows:clean})});
                    showNotice('Imported '+result.imported+' questions'+(result.skipped?' ('+result.skipped+' skipped)':'')+'.' ,'success');
                    importPreview.style.display='none';
                    importFile.value='';
                    parsedImportRows=[];
                    loadQuestions();
                } catch(e) { showNotice(e.message,'error'); }
                finally { importCommitBtn.disabled=false; importCommitBtn.textContent='Import valid rows'; }
            });
        }

        loadQuestions();
    }
    // =========================================================================
    // MODULE: Categories
    // =========================================================================
    function initCategories() {
        var allCategories = [];

        async function loadCategories() {
            try {
                var data = await hFetch(API+'/host/categories');
                allCategories = data.categories||[];
                renderCatList(allCategories);
            } catch(e) { showNotice(e.message,'error'); }
        }

        function renderCatList(cats) {
            var el = document.getElementById('trivia-cat-list');
            if (!el) return;
            if (!cats.length) { el.innerHTML='<p class="trivia-host-empty">No categories yet.</p>'; return; }
            el.innerHTML = '<table class="widefat striped"><thead><tr><th>Name</th><th>Questions</th><th></th></tr></thead><tbody>' +
                cats.map(function(c){
                    return '<tr><td><strong>'+escH(c.name)+'</strong>'+(c.description?'<br><small style="color:#6b7280;">'+escH(c.description)+'</small>':'')+'</td>' +
                        '<td>'+(c.question_count||0)+'</td>' +
                        '<td class="trivia-col-actions">' +
                        '<button class="button button-small trivia-cat-edit-btn" data-id="'+c.id+'" data-name="'+escH(c.name)+'" data-desc="'+escH(c.description||'')+'">Edit</button> ' +
                        '<button class="button button-small trivia-cat-del-btn" data-id="'+c.id+'" data-name="'+escH(c.name)+'">Delete</button>' +
                        '</td></tr>';
                }).join('') + '</tbody></table>';
            el.querySelectorAll('.trivia-cat-edit-btn').forEach(function(btn){
                btn.addEventListener('click',function(){
                    document.getElementById('trivia-cat-id').value   = btn.dataset.id;
                    document.getElementById('trivia-cat-name').value = btn.dataset.name;
                    document.getElementById('trivia-cat-desc').value = btn.dataset.desc||'';
                    document.getElementById('trivia-cat-form-title').textContent='Edit category';
                    document.getElementById('trivia-cat-cancel-btn').style.display='inline-block';
                    document.getElementById('trivia-cat-name').focus();
                });
            });
            el.querySelectorAll('.trivia-cat-del-btn').forEach(function(btn){
                btn.addEventListener('click', async function(){
                    if (!confirm('Delete category "'+btn.dataset.name+'"? Questions using it will be uncategorised.')) return;
                    try {
                        await hFetch(API+'/host/category/'+btn.dataset.id,{method:'DELETE'});
                        showNotice('Category deleted.','success');
                        loadCategories();
                    } catch(e) { showNotice(e.message,'error'); }
                });
            });
        }

        var catForm = document.getElementById('trivia-cat-form');
        if (catForm) {
            catForm.addEventListener('submit', async function(e){
                e.preventDefault();
                var id  = document.getElementById('trivia-cat-id').value;
                var btn = document.getElementById('trivia-cat-save-btn');
                btn.disabled=true; btn.textContent='Saving…';
                try {
                    await hFetch(API+'/host/category',{method:'POST',body:JSON.stringify({
                        id:id||null,
                        name:document.getElementById('trivia-cat-name').value.trim(),
                        description:document.getElementById('trivia-cat-desc').value.trim(),
                    })});
                    showNotice('Category saved.','success');
                    catForm.reset();
                    document.getElementById('trivia-cat-id').value='';
                    document.getElementById('trivia-cat-form-title').textContent='New category';
                    document.getElementById('trivia-cat-cancel-btn').style.display='none';
                    loadCategories();
                } catch(err) { showNotice(err.message,'error'); }
                finally { btn.disabled=false; btn.textContent='Save category'; }
            });
        }
        var cancelCatBtn = document.getElementById('trivia-cat-cancel-btn');
        if (cancelCatBtn) cancelCatBtn.addEventListener('click',function(){
            document.getElementById('trivia-cat-form').reset();
            document.getElementById('trivia-cat-id').value='';
            document.getElementById('trivia-cat-form-title').textContent='New category';
            cancelCatBtn.style.display='none';
        });

        loadCategories();
    }
    // =========================================================================
    // MODULE: Quizzes
    // =========================================================================
    function initQuizzes() {
        var activeQuizId  = null;
        var allQuestions  = [];

        async function loadQuizzes() {
            try {
                var data = await hFetch(API+'/host/quizzes');
                renderQuizList(data.quizzes||[]);
            } catch(e) { showNotice(e.message,'error'); }
        }

        function renderQuizList(quizzes) {
            var el = document.getElementById('trivia-quiz-list');
            if (!el) return;
            if (!quizzes.length) { el.innerHTML='<p class="trivia-host-empty">No quizzes yet.</p>'; return; }
            el.innerHTML = '<table class="widefat striped"><thead><tr><th>Title</th><th>Qs</th><th></th></tr></thead><tbody>' +
                quizzes.map(function(q){
                    return '<tr><td>'+escH(q.title)+'</td><td>'+(q.question_count||0)+'</td>' +
                        '<td class="trivia-col-actions">' +
                        '<button class="button button-small trivia-quiz-select-btn" data-id="'+q.id+'" data-title="'+escH(q.title)+'">Manage</button> ' +
                        '<button class="button button-small trivia-quiz-edit-btn" data-id="'+q.id+'" data-title="'+escH(q.title)+'" data-desc="'+escH(q.description||'')+'">Edit</button> ' +
                        '<button class="button button-small trivia-quiz-del-btn" data-id="'+q.id+'">Delete</button>' +
                        '</td></tr>';
                }).join('') + '</tbody></table>';
            el.querySelectorAll('.trivia-quiz-select-btn').forEach(function(btn){
                btn.addEventListener('click',function(){ openQuiz(btn.dataset.id,btn.dataset.title); });
            });
            el.querySelectorAll('.trivia-quiz-edit-btn').forEach(function(btn){
                btn.addEventListener('click',function(){ populateQuizForm(btn.dataset.id,btn.dataset.title,btn.dataset.desc); });
            });
            el.querySelectorAll('.trivia-quiz-del-btn').forEach(function(btn){
                btn.addEventListener('click',function(){ deleteQuiz(btn.dataset.id); });
            });
        }

        async function openQuiz(id, title) {
            activeQuizId = parseInt(id,10);
            var nameEl = document.getElementById('trivia-quiz-name');
            if (nameEl) nameEl.textContent = title;
            document.getElementById('trivia-quiz-questions-panel').style.display='';
            document.getElementById('trivia-add-q-panel').style.display='';
            await Promise.all([loadQuizQuestions(), loadAllQuestionsForAdd()]);
        }

        async function loadQuizQuestions() {
            if (!activeQuizId) return;
            try {
                var data = await hFetch(API+'/host/quiz/'+activeQuizId+'/questions');
                renderQuizQuestions(data.questions||[]);
            } catch(e) { showNotice(e.message,'error'); }
        }

        function renderQuizQuestions(questions) {
            var el = document.getElementById('trivia-quiz-q-list');
            if (!el) return;
            if (!questions.length) { el.innerHTML='<p class="trivia-host-empty">No questions yet. Add them from the right.</p>'; return; }
            el.innerHTML = '<table class="widefat striped"><thead><tr>' +
                '<th style="width:2.5rem">#</th><th>Question</th><th>Pts</th><th></th>' +
                '</tr></thead><tbody>' +
                questions.map(function(q,i){
                    return '<tr><td>'+(i+1)+'</td><td>'+escH(q.question_text)+'</td><td>'+q.points+'</td>' +
                        '<td class="trivia-col-actions">' +
                        '<button class="button button-small trivia-qmove-up" data-id="'+q.id+'" aria-label="Move up"'+(i===0?' disabled':'')+'>↑</button> ' +
                        '<button class="button button-small trivia-qmove-down" data-id="'+q.id+'" aria-label="Move down"'+(i===questions.length-1?' disabled':'')+'>↓</button> ' +
                        '<button class="button button-small trivia-qremove" data-id="'+q.id+'" aria-label="Remove">✕</button>' +
                        '</td></tr>';
                }).join('') + '</tbody></table>';
            el.querySelectorAll('.trivia-qmove-up').forEach(function(btn){
                btn.addEventListener('click',function(){ moveQ(btn.dataset.id,'up'); });
            });
            el.querySelectorAll('.trivia-qmove-down').forEach(function(btn){
                btn.addEventListener('click',function(){ moveQ(btn.dataset.id,'down'); });
            });
            el.querySelectorAll('.trivia-qremove').forEach(function(btn){
                btn.addEventListener('click',function(){ removeFromQuiz(btn.dataset.id); });
            });
        }

        async function moveQ(questionId, direction) {
            try {
                await hFetch(API+'/host/quiz/'+activeQuizId+'/questions/'+questionId+'/move',
                    {method:'POST',body:JSON.stringify({direction:direction})});
                loadQuizQuestions();
            } catch(e) { showNotice(e.message,'error'); }
        }

        async function removeFromQuiz(questionId) {
            try {
                await hFetch(API+'/host/quiz/'+activeQuizId+'/questions/'+questionId,{method:'DELETE'});
                showNotice('Removed from quiz.','success');
                loadQuizQuestions();
                renderAddQList(allQuestions);
            } catch(e) { showNotice(e.message,'error'); }
        }

        async function loadAllQuestionsForAdd() {
            try {
                var data    = await hFetch(API+'/host/questions');
                allQuestions = data.questions||[];
                renderAddQList(allQuestions);
                var tagData = await hFetch(API+'/host/question-tags');
                var sel = document.getElementById('trivia-add-q-filter');
                if (sel) {
                    sel.innerHTML = '<option value="">All tags</option>' +
                        (tagData.tags||[]).map(function(t){
                            return '<option value="'+escH(t)+'">'+escH(t)+'</option>';
                        }).join('');
                }
            } catch(e) {}
        }

        function renderAddQList(questions) {
            var filter = (document.getElementById('trivia-add-q-filter')||{}).value||'';
            var search = ((document.getElementById('trivia-add-q-search')||{}).value||'').toLowerCase();
            var filtered = questions.filter(function(q){
                return (!filter||(q.tags||'').toLowerCase().indexOf(filter)>-1) &&
                       (!search||q.question_text.toLowerCase().indexOf(search)>-1);
            });
            var el = document.getElementById('trivia-add-q-list');
            if (!el) return;
            if (!filtered.length) { el.innerHTML='<p class="trivia-host-empty">No questions match.</p>'; return; }
            el.innerHTML = '<table class="widefat striped"><thead><tr><th>Question</th><th>Tags</th><th></th></tr></thead><tbody>' +
                filtered.map(function(q){
                    return '<tr><td>'+escH(q.question_text)+'</td>' +
                        '<td class="trivia-col-tags">'+escH(q.tags||'—')+'</td>' +
                        '<td><button class="button button-small trivia-qadd-btn" data-id="'+q.id+'">Add</button></td></tr>';
                }).join('') + '</tbody></table>';
            el.querySelectorAll('.trivia-qadd-btn').forEach(function(btn){
                btn.addEventListener('click', async function(){
                    try {
                        await hFetch(API+'/host/quiz/'+activeQuizId+'/questions',
                            {method:'POST',body:JSON.stringify({question_id:parseInt(btn.dataset.id,10)})});
                        showNotice('Added to quiz.','success');
                        loadQuizQuestions();
                    } catch(e) { showNotice(e.message,'error'); }
                });
            });
        }

        function populateQuizForm(id, title, desc) {
            document.getElementById('trivia-quiz-id').value    = id;
            document.getElementById('trivia-quiz-title').value = title;
            document.getElementById('trivia-quiz-desc').value  = desc||'';
            document.getElementById('trivia-quiz-form-title').textContent = 'Edit quiz';
            document.getElementById('trivia-quiz-cancel-btn').style.display = 'inline-block';
        }

        async function deleteQuiz(id) {
            if (!confirm('Delete this quiz? Questions in the bank are kept.')) return;
            try {
                await hFetch(API+'/host/quiz/'+id,{method:'DELETE'});
                showNotice('Quiz deleted.','success');
                if (activeQuizId==id) {
                    activeQuizId=null;
                    document.getElementById('trivia-quiz-questions-panel').style.display='none';
                    document.getElementById('trivia-add-q-panel').style.display='none';
                }
                loadQuizzes();
            } catch(e) { showNotice(e.message,'error'); }
        }

        var quizForm = document.getElementById('trivia-quiz-form');
        if (quizForm) {
            quizForm.addEventListener('submit', async function(e){
                e.preventDefault();
                var id  = document.getElementById('trivia-quiz-id').value;
                var btn = document.getElementById('trivia-quiz-save-btn');
                btn.disabled=true; btn.textContent='Saving…';
                try {
                    await hFetch(API+'/host/quiz',{method:'POST',body:JSON.stringify({
                        id:id||null,
                        title:document.getElementById('trivia-quiz-title').value.trim(),
                        description:document.getElementById('trivia-quiz-desc').value.trim(),
                    })});
                    showNotice('Quiz saved.','success');
                    quizForm.reset();
                    document.getElementById('trivia-quiz-id').value='';
                    document.getElementById('trivia-quiz-form-title').textContent='Create quiz';
                    document.getElementById('trivia-quiz-cancel-btn').style.display='none';
                    loadQuizzes();
                } catch(err) { showNotice(err.message,'error'); }
                finally { btn.disabled=false; btn.textContent='Save quiz'; }
            });
        }
        var cancelQuizBtn = document.getElementById('trivia-quiz-cancel-btn');
        if (cancelQuizBtn) cancelQuizBtn.addEventListener('click',function(){
            document.getElementById('trivia-quiz-form').reset();
            document.getElementById('trivia-quiz-id').value='';
            document.getElementById('trivia-quiz-form-title').textContent='Create quiz';
            cancelQuizBtn.style.display='none';
        });
        var addSearch = document.getElementById('trivia-add-q-search');
        if (addSearch) addSearch.addEventListener('input',function(){ renderAddQList(allQuestions); });
        var addFilter = document.getElementById('trivia-add-q-filter');
        if (addFilter) addFilter.addEventListener('change',function(){ renderAddQList(allQuestions); });

        loadQuizzes();
    }
    // =========================================================================
    // MODULE: Content
    // =========================================================================
    function initContent() {
        var allPages = [];

        async function loadPages() {
            try {
                var data = await hFetch(API+'/host/content');
                allPages = data.pages||[];
                renderPageList(allPages);
            } catch(e) { showNotice(e.message,'error'); }
        }

        function renderPageList(pages) {
            var el = document.getElementById('trivia-content-list');
            if (!el) return;
            if (!pages.length) { el.innerHTML='<p class="trivia-host-empty">No content pages yet.</p>'; return; }
            el.innerHTML = '<table class="widefat striped"><thead><tr><th>Title</th><th></th></tr></thead><tbody>' +
                pages.map(function(p){
                    return '<tr><td>'+escH(p.title)+'</td>' +
                        '<td class="trivia-col-actions">' +
                        '<button class="button button-small trivia-content-edit-btn" data-id="'+p.id+'">Edit</button> ' +
                        '<button class="button button-small trivia-content-del-btn" data-id="'+p.id+'">Delete</button>' +
                        '</td></tr>';
                }).join('') + '</tbody></table>';
            el.querySelectorAll('.trivia-content-edit-btn').forEach(function(btn){
                btn.addEventListener('click',function(){ editPage(btn.dataset.id); });
            });
            el.querySelectorAll('.trivia-content-del-btn').forEach(function(btn){
                btn.addEventListener('click',function(){ deletePage(btn.dataset.id); });
            });
        }

        function editPage(id) {
            var p = allPages.find(function(p){ return String(p.id)===String(id); });
            if (!p) return;
            document.getElementById('trivia-content-id').value    = p.id;
            document.getElementById('trivia-content-title').value = p.title;
            if (typeof tinymce!=='undefined' && tinymce.get('trivia-content-body')) {
                tinymce.get('trivia-content-body').setContent(p.body||'');
            } else {
                var ta = document.getElementById('trivia-content-body');
                if (ta) ta.value = p.body||'';
            }
            document.getElementById('trivia-content-form-title').textContent = 'Edit: '+p.title;
            document.getElementById('trivia-content-cancel-btn').style.display='inline-block';
            document.getElementById('trivia-content-title').focus();
        }

        async function deletePage(id) {
            if (!confirm('Delete this content page?')) return;
            try {
                await hFetch(API+'/host/content/'+id,{method:'DELETE'});
                showNotice('Page deleted.','success');
                loadPages();
            } catch(e) { showNotice(e.message,'error'); }
        }

        function getEditorContent() {
            if (typeof tinymce!=='undefined' && tinymce.get('trivia-content-body')) {
                return tinymce.get('trivia-content-body').getContent();
            }
            var ta = document.getElementById('trivia-content-body');
            return ta ? ta.value : '';
        }

        function resetContentForm() {
            document.getElementById('trivia-content-id').value='';
            document.getElementById('trivia-content-title').value='';
            if (typeof tinymce!=='undefined' && tinymce.get('trivia-content-body')) {
                tinymce.get('trivia-content-body').setContent('');
            } else {
                var ta = document.getElementById('trivia-content-body');
                if (ta) ta.value='';
            }
            document.getElementById('trivia-content-form-title').textContent='New content page';
            document.getElementById('trivia-content-cancel-btn').style.display='none';
        }

        var form = document.getElementById('trivia-content-form');
        if (form) {
            form.addEventListener('submit', async function(e){
                e.preventDefault();
                var id  = document.getElementById('trivia-content-id').value;
                var btn = document.getElementById('trivia-content-save-btn');
                btn.disabled=true; btn.textContent='Saving…';
                try {
                    await hFetch(API+'/host/content',{method:'POST',body:JSON.stringify({
                        id:id||null,
                        title:document.getElementById('trivia-content-title').value.trim(),
                        body:getEditorContent(),
                    })});
                    showNotice('Content page saved.','success');
                    resetContentForm();
                    loadPages();
                } catch(err) { showNotice(err.message,'error'); }
                finally { btn.disabled=false; btn.textContent='Save page'; }
            });
        }
        var cancelBtn = document.getElementById('trivia-content-cancel-btn');
        if (cancelBtn) cancelBtn.addEventListener('click',resetContentForm);

        loadPages();
    }
    // =========================================================================
    // Boot
    // =========================================================================
    function boot() {
        if (PAGE === 'questions')  { initQuestions();  return; }
        if (PAGE === 'categories') { initCategories(); return; }
        if (PAGE === 'quizzes')    { initQuizzes();    return; }
        if (PAGE === 'content')    { initContent();    return; }
    }

    if (document.readyState==='loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

}());
