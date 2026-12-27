// Report content, including all manuscript text, is rendered as plain text.
function add(parent, tag, text = '', className = '') {
  const node = document.createElement(tag);
  node.className = className;
  node.textContent = text;
  parent.append(node);
  return node;
}

function button(parent, title, action) {
  const control = add(parent, 'button', title, 'button secondary');
  control.type = 'button';
  control.addEventListener('click', action);
}

function metric(row, label, value) {
  const item = add(row, 'div', label, 'metric');
  add(item, 'strong', value ?? '—');
}

function percent(rate, digits = 1) {
  return rate != null && rate !== '' && Number.isFinite(Number(rate))
    ? Number(rate).toFixed(digits) + '%' : '—';
}

function renderVipSummary(panel, summary) {
  add(panel, 'p', '综合风险参考值反映片段特征，不能据此推算 AI 生成的字数或作者使用 AI 的概率。');
  if (!summary) return;
  if (summary.analysis) add(panel, 'p', summary.analysis);
  if (Array.isArray(summary.chapters) && summary.chapters.length) {
    const details = add(panel, 'details', '', 'chapters');
    add(details, 'summary', '查看章节统计');
    const table = add(details, 'table');
    const header = add(add(table, 'thead'), 'tr');
    for (const label of ['章节', '标记片段', '未标记片段', '风险值']) add(header, 'th', label).scope = 'col';
    const rows = add(table, 'tbody');
    for (const chapter of summary.chapters) {
      const children = Array.isArray(chapter.children) ? chapter.children : [];
      for (const item of [chapter, ...children]) {
        const row = add(rows, 'tr');
        const suffix = item === chapter && children.length ? '（汇总）' : '';
        add(row, 'th', item.name + suffix).scope = 'row';
        add(row, 'td', item.suspected ?? '—');
        add(row, 'td', item.normal ?? '—');
        add(row, 'td', percent(item.ratio, 2));
      }
    }
    add(details, 'p', '章节风险值包含未标记片段的分数。汇总行已计入各小节。');
  }
  if (Array.isArray(summary.suggestions) && summary.suggestions.length) {
    add(panel, 'h3', '复核建议');
    const list = add(panel, 'ol');
    for (const item of summary.suggestions) add(list, 'li', item.text);
  }
}

function renderDetection(panel, data) {
  const vip = data.platform_code === 'vip';
  const metrics = add(panel, 'div', '', 'metrics');
  metric(metrics, vip ? '综合风险参考值' : 'AI 特征率', percent(data.ai_rate, vip ? 2 : 1));
  metric(metrics, '总字符数', data.total_chars);
  if (vip) {
    const summary = data.segment_details_available === false ? null : data.vip_summary;
    if (summary?.scope_chars != null) metric(metrics, '参与预检字符', summary.scope_chars);
    const grade = [summary?.grade ?? data.vip_grade, summary?.grade_name ?? data.vip_grade_name];
    metric(metrics, '风险等级', grade.filter(Boolean).join(' · ') || '—');
    renderVipSummary(panel, summary);
  } else {
    metric(metrics, '显著特征字符', data.ai_chars);
    metric(metrics, '疑似特征字符', data.suspected_chars);
    const zones = ['front_rate', 'mid_rate', 'back_rate'].map(key => percent(data[key]));
    if (zones.some(value => value !== '—')) {
      add(panel, 'p', '分区特征率　前部 ' + zones[0] + '　中部 ' + zones[1] + '　后部 ' + zones[2]);
    }
  }
  if (data.segment_details_available === false || !Array.isArray(data.segments)) {
    add(panel, 'p', '这份报告没有可用的逐段明细，无法判断是否有标记片段。');
    return;
  }
  const flagged = data.segments.filter(s => s.label === 'significant' || s.label === 'suspected');
  if (!flagged.length) {
    add(panel, 'p', '本次没有标记片段。请结合原文与研究材料复核。');
    return;
  }
  add(panel, 'h3', '待复核片段 · ' + flagged.length);
  const list = add(panel, 'div', '', 'review');
  flagged.forEach((segment, index) => {
    const card = add(list, 'div', '', 'flag ' + segment.label);
    const labels = vip ? ['疑似 AI 生成', '疑似混合润色'] : ['显著特征', '疑似特征'];
    const label = labels[segment.label === 'significant' ? 0 : 1];
    add(card, 'h3', [String(index + 1).padStart(2, '0'), label, segment.section].filter(Boolean).join(' · '));
    add(card, 'div', segment.text, 'excerpt');
  });
}

function download(text, name) {
  const link = document.createElement('a');
  link.href = URL.createObjectURL(new Blob(['\uFEFF', text], {type: 'text/plain;charset=utf-8'}));
  link.download = name;
  link.click();
  setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

function renderRewrite(panel, data, demo) {
  const text = data.rewritten_text;
  if (typeof text !== 'string' || !text.trim()) {
    add(panel, 'p', '未收到可显示的改写正文，请保留任务号并联系站点管理员。');
    return;
  }
  const actions = add(panel, 'div', '', 'actions');
  button(actions, '复制改写全文', async () => {
    try {
      await navigator.clipboard.writeText(text);
      feedback.textContent = '全文已复制';
    } catch {
      full.open = true;
      feedback.textContent = '浏览器无法自动复制，请在下方手动选取全文。';
    }
  });
  button(actions, '下载 TXT', () => download(text, demo ? '改写示例.txt' : '改写结果.txt'));
  const feedback = add(actions, 'span');
  feedback.setAttribute('role', 'status');
  const full = add(panel, 'details');
  add(full, 'summary', '查看改写全文');
  add(full, 'div', text, 'excerpt');
  const diffs = Array.isArray(data.diffs) ? data.diffs : [];
  const changed = diffs.filter(diff => diff.changed);
  if (!changed.length) {
    full.open = true;
    if (diffs.length) add(panel, 'p', '没有发生变化的段落。');
    return;
  }
  const list = add(panel, 'div', '', 'review');
  changed.forEach((diff, i) => {
    const card = add(list, 'article');
    const paragraph = Number.isInteger(diff.index) ? diff.index + 1 : i + 1;
    add(card, 'h3', '第 ' + paragraph + ' 段');
    const pair = add(card, 'div', '', 'compare');
    for (const [key, label, style] of [['original', '原文', 'before'], ['rewritten', '改写后', 'after']]) {
      const side = add(pair, 'div', '', style);
      add(side, 'h3', label);
      add(side, 'div', diff[key], 'excerpt');
    }
    if (diff.changes) add(card, 'p', diff.changes);
  });
}

export function renderReport(container, service, result, closeDemo) {
  const demo = Boolean(closeDemo);
  const data = result.upstream_result ?? result;
  const detect = service === 'aigc_check';
  const report = document.createDocumentFragment();
  const header = add(report, 'div', '', 'line');
  const style = data.platform_code === 'vip' ? '维普风格' : '知网风格';
  add(header, 'h2', (demo ? '示例 · ' : '') + (detect ? style + '检测报告' : '改写对照'));
  if (demo) {
    const actions = add(header, 'div', '', 'line');
    if (detect) {
      const other = data.platform_code === 'vip' ? 'cnki' : 'vip';
      button(actions, other === 'vip' ? '查看维普示例' : '查看知网示例', () => {
        renderReport(container, service, exampleFor(service, other), closeDemo);
        container.focus({preventScroll: true});
      });
    }
    button(actions, '收起示例', closeDemo);
    add(report, 'p', '以下为虚构示例，仅展示阅读方式。没有上传你的论文，也不会扣费。');
  } else {
    const receipt = [];
    if (result.api_request?.idempotent) receipt.push('已返回原结果，未重复扣费');
    if (result.charged_amount != null) receipt.push('本次扣费 ¥' + result.charged_amount);
    if (result.balance_after != null) receipt.push('结算后余额 ¥' + result.balance_after);
    add(header, 'strong', receipt.join('　'));
    const task = [data.title, data.task_no || result.request_id].filter(Boolean);
    if (service === 'reduce_aigc' && data.platform_code) task.push(style);
    if (task.length) add(report, 'p', task.join(' · '));
  }
  if (detect) renderDetection(report, data);
  else renderRewrite(report, data, demo);
  container.replaceChildren(report);
  container.hidden = false;
}

export function exampleFor(service, platform = 'cnki') {
  if (service === 'aigc_check') {
    const segments = [
      {label: 'significant', section: '引言 · 节选', text: '在社会不断发展的背景下，改善社区公共空间具有十分重要的现实意义。'},
      {label: 'suspected', section: '讨论 · 节选', text: '由此可以看出，多种因素的共同作用对居民的活动选择产生了一定影响。'},
    ];
    if (platform === 'vip') {
      return {
        platform_code: 'vip', ai_rate: 19.25, total_chars: 2400, segments,
        vip_summary: {
          grade: 'B', grade_name: '轻度风险', scope_chars: 2180,
          suggestions: [{text: '回看居民访谈，确认引言中的问题有记录支持。对照观察数据，写清讨论中所指的具体因素。'}],
          chapters: [
            {name: '中文摘要', suspected: 0, normal: 1, ratio: 4},
            {name: '正文', suspected: 2, normal: 5, ratio: 21.43, children: [
              {name: '引言', suspected: 1, normal: 2, ratio: 26},
              {name: '讨论', suspected: 1, normal: 3, ratio: 18},
            ]},
          ],
        },
      };
    }
    return {
      platform_code: 'cnki', ai_rate: 12.5, total_chars: 2400, ai_chars: 300, suspected_chars: 120,
      front_rate: 10, mid_rate: 20, back_rate: 0, segments,
    };
  }
  const [original, rewritten, changes] = service === 'reduce_aigc'
    ? ['为了能够更加深入地了解居民对公园的使用情况，研究团队采取了实地观察的方法，记录了各时段的人流量。',
       '为了解居民如何使用公园，研究团队到现场记录了各时段的人流量。',
       '精简目的和方法的表述，保留观察对象与记录指标。']
    : ['本次调查的对象为社区居民。本次调查的内容包括居民到访公园的频率和居民在公园停留的时间。',
       '本次调查了解了社区居民到访公园的频率和每次停留的时间。',
       '合并反复出现的主语，保留到访频率与停留时间两项指标。'];
  return {rewritten_text: rewritten, diffs: [{index: 0, changed: true, original, rewritten, changes}]};
}
