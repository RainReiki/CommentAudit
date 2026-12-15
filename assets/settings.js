(function () {
    'use strict';

    document.querySelectorAll('.commentaudit-config').forEach(function (form) {
        var tablist = form.querySelector('.commentaudit-config-tabs');
        if (!tablist) return;

        var tabs = Array.from(tablist.querySelectorAll('[role="tab"]'));
        var panels = tabs.map(function (tab) {
            return form.querySelector('#' + tab.getAttribute('aria-controls'));
        });
        if (!tabs.length || panels.some(function (panel) { return !panel; })) return;

        function select(index) {
            tabs.forEach(function (tab, position) {
                var selected = position === index;
                tab.setAttribute('aria-selected', String(selected));
                tab.tabIndex = selected ? 0 : -1;
                panels[position].hidden = !selected;
            });
            var group = form.querySelector('[name="settingsGroup"]');
            if (group) group.value = panels[index].id.replace('ca-category-', '');
            if (window.history.replaceState) {
                window.history.replaceState(null, '', '#' + panels[index].id);
            }
        }

        tabs.forEach(function (tab, index) {
            panels[index].setAttribute('role', 'tabpanel');
            panels[index].setAttribute('aria-labelledby', tab.id);
            tab.addEventListener('click', function () { select(index); });
            tab.addEventListener('keydown', function (event) {
                var next;
                switch (event.key) {
                    case 'ArrowLeft':
                    case 'ArrowUp':
                        next = (index + tabs.length - 1) % tabs.length;
                        break;
                    case 'ArrowRight':
                    case 'ArrowDown':
                        next = (index + 1) % tabs.length;
                        break;
                    case 'Home':
                        next = 0;
                        break;
                    case 'End':
                        next = tabs.length - 1;
                        break;
                    default:
                        return;
                }
                event.preventDefault();
                select(next);
                tabs[next].focus();
            });
        });

        // Hidden panels stay in the form. Reveal the first invalid field before native validation focuses it.
        var validating = false;
        form.addEventListener('invalid', function (event) {
            if (validating) return;
            var disclosure = event.target.closest('details');
            while (disclosure) {
                disclosure.open = true;
                disclosure = disclosure.parentElement.closest('details');
            }
            var index = panels.indexOf(event.target.closest('[role="tabpanel"]'));
            if (index === -1) return;
            validating = true;
            select(index);
            setTimeout(function () { validating = false; }, 0);
        }, true);

        function normalizeHash(hash) {
            var aliases = { service: 'connection', model: 'connection', quota: 'system', local: 'rules', updates: 'system' };
            var name = hash.replace('#ca-category-', '');
            return '#ca-category-' + (aliases[name] || name);
        }
        var initialHash = window.location.hash ? normalizeHash(window.location.hash) : '';
        if (form.getAttribute('data-update-pending') === '1') initialHash = '#ca-category-system';
        if (!initialHash) initialHash = '#ca-category-' + (form.getAttribute('data-initial-panel') || 'connection');
        var initial = panels.findIndex(function (panel) { return '#' + panel.id === initialHash; });
        select(initial >= 0 ? initial : 0);
        tablist.hidden = false;
        window.addEventListener('hashchange', function () {
            var index = panels.findIndex(function (panel) { return '#' + panel.id === normalizeHash(window.location.hash); });
            if (index >= 0) select(index);
        });
        var saveStatus = form.querySelector('.commentaudit-config-footer');
        var saveBar = form.querySelector('.typecho-option-submit');
        if (saveStatus && saveBar) saveBar.insertBefore(saveStatus, saveBar.firstChild);

        var dirty = false;
        var status = form.querySelector('[data-commentaudit-save-status]');
        function markChanged(event) {
            if (event.target.name === 'settingsGroup') return;
            dirty = true;
            form.classList.add('is-dirty');
            if (status) status.textContent = '有未保存的修改，请点击“保存设置”。';
        }
        form.addEventListener('input', markChanged);
        form.addEventListener('change', markChanged);
        window.addEventListener('beforeunload', function (event) {
            if (!dirty) return;
            event.preventDefault();
            event.returnValue = '';
        });
        form.addEventListener('submit', function () {
            dirty = false;
            if (status) status.textContent = '正在保存…';
        });

        function updateDependencies() {
            var language = form.querySelector('select[name="englishRuleAction"]') || form.querySelector('[name="englishRuleAction"]:checked');
            var ratio = form.querySelector('[name="englishRatioThreshold"]');
            if (ratio && language) ratio.disabled = language.value === 'off';
            var rate = form.querySelector('[name="ipRateLimit"]');
            var rateWindow = form.querySelector('[name="ipRateWindow"]');
            if (rate && rateWindow) rateWindow.disabled = Number(rate.value) === 0;
        }
        form.addEventListener('change', updateDependencies);
        updateDependencies();

        var test = form.querySelector('[data-commentaudit-test]');
        var testResult = form.querySelector('[data-commentaudit-test-result]');
        if (test && testResult) test.addEventListener('click', function () {
            if (dirty) {
                testResult.textContent = '请先保存修改，再测试连接。';
                return;
            }
            test.disabled = true;
            testResult.textContent = '正在测试连接…';
            fetch(test.getAttribute('data-commentaudit-test'), { method: 'POST', credentials: 'same-origin' })
                .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
                .then(function (data) {
                    testResult.textContent = data.success
                        ? '连接正常' + (data.result && data.result.latency_ms ? ' · ' + data.result.latency_ms + ' ms' : '')
                        : data.message || '连接失败，请检查服务地址、模型和密钥。';
                })
                .catch(function () { testResult.textContent = '测试失败，请检查网络或重新登录。'; })
                .finally(function () { test.disabled = false; });
        });
    });
})();

(function () {
    'use strict';

    var input = document.querySelector('input[name="deepseekModel"][data-commentaudit-models]');
    if (!input || !input.parentNode) return;

    var url = input.getAttribute('data-commentaudit-models');
    if (!url) return;

    var tools = document.createElement('div');
    tools.className = 'commentaudit-model-tools';

    var form = input.closest('form');
    var button = form.querySelector('[data-commentaudit-models-button]');
    var status = form.querySelector('[data-commentaudit-models-result]');
    if (!button || !status) return;

    var select = document.createElement('select');
    select.className = 'text';
    select.style.display = 'none';
    select.setAttribute('aria-label', '模型列表');

    tools.appendChild(select);
    input.parentNode.insertBefore(tools, input.nextSibling);

    button.addEventListener('click', function () {
        if (input.closest('form').classList.contains('is-dirty')) {
            status.textContent = '请先保存修改，再获取模型列表';
            return;
        }
        button.disabled = true;
        select.style.display = 'none';
        select.innerHTML = '';
        status.textContent = '获取中…';
        fetch(url, { method: 'POST', credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || !data.success) {
                    status.textContent = (data && data.message) || '获取失败，请检查服务地址和密钥';
                    return;
                }
                var models = data.models || [];
                if (!models.length) {
                    status.textContent = '没有找到模型';
                    return;
                }

                var current = input.value.trim();
                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = '选择模型…';
                select.appendChild(placeholder);

                var foundCurrent = false;
                models.forEach(function (id) {
                    var option = document.createElement('option');
                    option.value = id;
                    option.textContent = id;
                    select.appendChild(option);
                    if (id === current) {
                        foundCurrent = true;
                    }
                });

                if (current && !foundCurrent) {
                    var currentOption = document.createElement('option');
                    currentOption.value = current;
                    currentOption.textContent = current + '（当前）';
                    select.appendChild(currentOption);
                }

                select.value = current || '';
                select.style.display = '';
                status.textContent = '找到 ' + models.length + ' 个模型，请选择';
            })
            .catch(function () {
                status.textContent = '请求失败，请检查网络或登录状态';
            })
            .finally(function () {
                button.disabled = false;
            });
    });

    select.addEventListener('change', function () {
        if (!select.value) return;
        input.value = select.value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        status.textContent = '已选择 ' + select.value;
    });
})();
