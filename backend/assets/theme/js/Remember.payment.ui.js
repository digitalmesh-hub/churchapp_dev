/**
 * Payments module.
 *  - Member search page (#pay-find): search families, pick one, open their payments.
 *  - Member payments page (#pay-form): fund lines with live period and overlap hints, ajax save.
 * The server repeats every check when saving; the hints here are only for convenience.
 */
(function ($) {
  'use strict'

  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

  function esc (value) {
    // safe for element text and for quoted attribute values
    return $('<div>').text(value === null || value === undefined ? '' : String(value)).html()
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;')
  }
  function csrf () {
    return { name: $('meta[name="csrf-param"]').attr('content'), value: $('meta[name="csrf-token"]').attr('content') }
  }

  /* ------------------------------------------------------------ page 1: member search */
  function initSearch ($root) {
    var searchUrl = $root.data('search-url')
    var memberUrl = $root.data('member-url')
    var $q = $('#pay-q')
    var $list = $('#pay-results')
    var hits = []
    var active = -1 // the one highlighted row, shared by mouse and keyboard
    var opening = false // a member was picked and its page is loading
    var mouseAt = null // last real pointer position, to ignore scroll-generated moves
    var timer = null
    var seq = 0

    function href (member) { return memberUrl + '/' + member.memberid }
    function highlight (index, scroll) {
      active = index
      var $rows = $list.find('a')
      $rows.removeClass('selected').attr('aria-selected', 'false')
      if (index < 0) return
      var $row = $rows.eq(index).addClass('selected').attr('aria-selected', 'true')
      if (!scroll) return
      // keep the highlighted row visible inside the scrolling list
      var top = $row.position().top
      var bottom = top + $row.outerHeight()
      if (top < 0) $list.scrollTop($list.scrollTop() + top)
      else if (bottom > $list.innerHeight()) $list.scrollTop($list.scrollTop() + bottom - $list.innerHeight())
    }
    function lock (index) {
      opening = true
      clearTimeout(timer)
      highlight(index, true)
      $q.prop('readonly', true)
      $list.addClass('is-opening').attr('aria-busy', 'true')
      $list.find('a').eq(index).addClass('opening')
        .append('<span class="pay-opening"><span class="pay-spin" aria-hidden="true"></span>Opening…</span>')
    }
    function unlock () {
      opening = false
      $q.prop('readonly', false)
      $list.removeClass('is-opening').removeAttr('aria-busy')
      $list.find('a.opening').removeClass('opening').find('.pay-opening').remove()
    }
    function open (index) {
      if (opening || !hits[index]) return
      lock(index)
      window.location.href = href(hits[index])
    }
    function render () {
      active = -1
      $list.scrollTop(0)
      if (!hits.length) {
        $list.html('<li class="pay-empty">No member found. Try the membership number.</li>').show()
        return
      }
      $list.html($.map(hits, function (m, i) {
        var sub = esc(m.family_name) + (m.zone ? ' · ' + esc(m.zone) : '')
        return '<li><a role="option" aria-selected="false" data-i="' + i + '" href="' + esc(href(m)) + '">' +
          '<b>' + esc(m.memberno) + ' · ' + esc(m.member_name) + '</b>' +
          '<small title="' + sub + '">' + sub + '</small></a></li>'
      }).join('')).show()
      if (hits.length === 1) highlight(0, false)
    }
    function search () {
      if (opening) return
      var term = $.trim($q.val())
      if (term.length < 2) {
        hits = []
        active = -1
        $list.hide().empty()
        return
      }
      var mine = ++seq
      $.getJSON(searchUrl, { term: term }, function (res) {
        if (mine !== seq || opening) return // a newer search started, or a member is already opening
        hits = (res && res.list) || []
        render()
      })
    }

    $q.on('input', function () {
      if (opening) return
      clearTimeout(timer)
      timer = setTimeout(search, 250)
    })
    $q.on('keydown', function (e) {
      if (opening) {
        if (e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp') e.preventDefault()
        return
      }
      if (e.key === 'Enter') {
        e.preventDefault()
        if (active >= 0) open(active)
      } else if (e.key === 'ArrowDown' && hits.length) {
        e.preventDefault()
        highlight(Math.min(active + 1, hits.length - 1), true)
      } else if (e.key === 'ArrowUp' && hits.length) {
        e.preventDefault()
        highlight(Math.max(active - 1, 0), true)
      }
    })
    // Only a real pointer move takes over the highlight. Keyboard scrolling slides
    // rows under a still pointer, and that must not move the highlight.
    $list.on('mousemove', 'a', function (e) {
      if (opening) return
      if (mouseAt && mouseAt.x === e.clientX && mouseAt.y === e.clientY) return
      mouseAt = { x: e.clientX, y: e.clientY }
      var i = Number($(this).data('i'))
      if (i !== active) highlight(i, false)
    })
    $list.on('focusin', 'a', function () {
      if (!opening) highlight(Number($(this).data('i')), false)
    })
    $list.on('click', 'a', function (e) {
      // Ctrl/Shift/Cmd-click opens a new tab: leave this page usable
      if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return
      e.preventDefault()
      open(Number($(this).data('i')))
    })
    // Back button can restore this page from cache in its "opening" state
    $(window).on('pageshow', function (e) {
      if (e.originalEvent && e.originalEvent.persisted) unlock()
    })
    $q.trigger('focus')
  }

  /* ------------------------------------------------------------ page 2: member payments */
  function initPaymentForm ($form) {
    var cfg = $form.data('config')
    var lines = []
    var key = 1

    function fund (id) { return $.grep(cfg.funds, function (f) { return f.id === Number(id) })[0] }
    function freq (v) { return $.grep(cfg.freqs, function (f) { return f.v === v })[0] }
    function pad (n) { return (n < 10 ? '0' : '') + n }
    function iso (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) }
    function nice (d) { return pad(d.getDate()) + ' ' + MONTHS[d.getMonth()] + ' ' + d.getFullYear() }
    function monthYear (s) { return MONTHS[Number(s.slice(5, 7)) - 1] + ' ' + s.slice(0, 4) }
    function span (from, to) { var a = monthYear(from); var b = monthYear(to); return a === b ? a : a + ' – ' + b }
    function money (n) { return '₹' + Number(n || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 }) }

    function period (l) {
      var f = freq(l.freq)
      var start = f.fixed || l.month
      var from = new Date(l.year, start - 1, 1)
      var to = new Date(l.year, start - 1 + f.m, 0)
      return { from: iso(from), to: iso(to), fromDate: from, toDate: to }
    }
    function suggestedAmount (l) {
      var f = fund(l.fund)
      return f && f.rate ? Math.round(f.rate * freq(l.freq).m * 100) / 100 : ''
    }
    // Start the new line the month after the fund's latest paid period, else this month.
    function newLine (fundId) {
      var f = fund(fundId)
      var l = { k: key++, fund: f.id, freq: f.freq, year: cfg.defaultYear, month: cfg.defaultMonth, amount: '', touched: false }
      var last = ''
      $.each(cfg.paid, function (_, p) { if (p.fund === f.id && p.to > last) last = p.to })
      if (last) {
        var next = new Date(Number(last.slice(0, 4)), Number(last.slice(5, 7)), 1)
        l.year = next.getFullYear()
        l.month = next.getMonth() + 1
      }
      // Calendar/financial year: the first whole year after the paid period, or the year we are in now.
      var fixed = freq(l.freq).fixed
      if (fixed) {
        if (last) l.year = l.month <= fixed ? l.year : l.year + 1
        else l.year = l.month >= fixed ? l.year : l.year - 1
      }
      if (cfg.years.indexOf(l.year) === -1) l.year = cfg.defaultYear
      l.amount = suggestedAmount(l)
      return l
    }
    function overlap (l, index) {
      var p = period(l)
      var clash = $.grep(cfg.paid, function (x) { return x.fund === l.fund && x.from <= p.to && x.to >= p.from })[0]
      if (clash) return 'Overlaps ' + fund(l.fund).code + ' ' + span(clash.from, clash.to) + ' already paid' + (clash.receipt ? ' (receipt ' + clash.receipt + ')' : '')
      for (var j = 0; j < lines.length; j++) {
        if (j === index || lines[j].fund !== l.fund) continue
        var q = period(lines[j])
        if (q.from <= p.to && q.to >= p.from) return 'Overlaps another line on this receipt'
      }
      return ''
    }
    function options (items, selected) {
      return $.map(items, function (it) {
        return '<option value="' + esc(it[0]) + '"' + (String(it[0]) === String(selected) ? ' selected' : '') + '>' + esc(it[1]) + '</option>'
      }).join('')
    }
    function render () {
      var years = $.map(cfg.years, function (y) { return [[y, y]] })
      $('#pay-lines').html($.map(lines, function (l, i) {
        var f = freq(l.freq)
        var p = period(l)
        var err = overlap(l, i)
        var label, picker
        if (f.fixed === 1) {
          label = 'Year'
          picker = '<select class="form-control" data-i="' + i + '" data-f="year" id="pay-y' + l.k + '">' + options(years, l.year) + '</select>'
        } else if (f.fixed) {
          label = 'Financial year'
          picker = '<select class="form-control" data-i="' + i + '" data-f="year" id="pay-y' + l.k + '">' +
            options($.map(cfg.years, function (y) { return [[y, 'FY ' + y + '–' + String(y + 1).slice(2) + ' (Apr–Mar)']] }), l.year) + '</select>'
        } else {
          label = 'From month'
          picker = '<select class="form-control" data-i="' + i + '" data-f="month" id="pay-m' + l.k + '" aria-label="Start month">' +
            options($.map(MONTHS, function (m, j) { return [[j + 1, m]] }), l.month) + '</select>' +
            '<select class="form-control" data-i="' + i + '" data-f="year" id="pay-y' + l.k + '" aria-label="Year">' + options(years, l.year) + '</select>'
        }
        return '<div class="pay-line">' +
          '<div class="pay-c-fund"><label for="pay-f' + l.k + '">Fund <span class="pay-req">*</span></label>' +
            '<select class="form-control" id="pay-f' + l.k + '" data-i="' + i + '" data-f="fund">' + options($.map(cfg.funds, function (x) { return [[x.id, x.label]] }), l.fund) + '</select></div>' +
          '<div class="pay-c-freq"><label for="pay-q' + l.k + '">Frequency <span class="pay-req">*</span></label>' +
            '<select class="form-control" id="pay-q' + l.k + '" data-i="' + i + '" data-f="freq">' + options($.map(cfg.freqs, function (x) { return [[x.v, x.t]] }), l.freq) + '</select></div>' +
          '<div class="pay-c-period"><label>' + label + ' <span class="pay-req">*</span></label><div class="pay-per">' + picker + '</div></div>' +
          '<div class="pay-c-amount"><label for="pay-a' + l.k + '">Amount (₹) <span class="pay-req">*</span></label>' +
            '<input type="text" inputmode="decimal" class="form-control" id="pay-a' + l.k + '" data-i="' + i + '" data-f="amount" value="' + esc(l.amount) + '"></div>' +
          '<div class="pay-c-del"><button type="button" class="btn btn-default pay-del" data-del="' + i + '" title="Remove line"' + (lines.length < 2 ? ' disabled' : '') + '>&times;</button></div>' +
          '<div class="pay-cover' + (err ? ' pay-err' : '') + '">' + (err ? esc(err) : 'Covers ' + nice(p.fromDate) + ' &rarr; ' + nice(p.toDate)) + '</div>' +
          '</div>'
      }).join(''))
      $('#pay-add').prop('disabled', lines.length >= cfg.maxLines)
      total()
    }
    function total () {
      var sum = 0
      $.each(lines, function (_, l) { sum += parseFloat(l.amount) || 0 })
      $('#pay-total').text(money(sum))
    }
    function showErrors (errors) {
      $('#pay-msg').html('<div class="alert alert-danger"><ul>' + $.map(errors, function (e) { return '<li>' + esc(e) + '</li>' }).join('') + '</ul></div>')
    }

    $('#pay-lines').on('change input', 'select, input', function (e) {
      var $el = $(this)
      var l = lines[Number($el.data('i'))]
      var field = $el.data('f')
      if (!l) return
      if (field === 'amount') {
        l.amount = $el.val()
        l.touched = true
        total()
        return
      }
      if (e.type === 'input') return // selects re-render on change only
      if (field === 'fund') {
        l.fund = Number($el.val())
        if (!l.touched) l.freq = fund(l.fund).freq
      } else if (field === 'freq') {
        l.freq = $el.val()
      } else {
        l[field] = Number($el.val())
      }
      if (!l.touched) l.amount = suggestedAmount(l)
      $('#pay-msg').empty()
      render()
    })
    $('#pay-lines').on('click', '[data-del]', function () {
      lines.splice(Number($(this).data('del')), 1)
      render()
    })
    $('#pay-add').on('click', function () {
      if (lines.length >= cfg.maxLines) return
      var used = $.map(lines, function (l) { return l.fund })
      var next = $.grep(cfg.funds, function (f) { return used.indexOf(f.id) === -1 })[0] || cfg.funds[0]
      lines.push(newLine(next.id))
      render()
    })

    $form.on('submit', function (e) {
      e.preventDefault()
      var errors = []
      $.each(lines, function (i, l) {
        var err = overlap(l, i)
        if (err) errors.push('Line ' + (i + 1) + ': ' + err + '.')
        if (!(parseFloat(l.amount) > 0)) errors.push('Line ' + (i + 1) + ': enter an amount greater than zero.')
      })
      if (!$.trim($('#pay-date').val())) errors.push('Enter the payment date.')
      if (errors.length) return showErrors(errors)

      var token = csrf()
      var data = {
        memberid: cfg.memberid,
        receipt_no: $.trim($('#pay-rno').val()),
        payment_date: $('#pay-date').val(),
        payment_mode: $('#pay-mode').val(),
        reference_no: $.trim($('#pay-ref').val()),
        remarks: $.trim($('#pay-rem').val()),
        lines: $.map(lines, function (l) {
          return { fund_type_id: l.fund, frequency: l.freq, year: l.year, month: l.month, amount: l.amount }
        })
      }
      data[token.name] = token.value

      var $save = $('#pay-save').prop('disabled', true).text('Saving…')
      $.post(cfg.saveUrl, data, function (res) {
        if (res && res.status === 'success') {
          window.location.reload()
          return
        }
        showErrors((res && res.errors) || ['Could not save the payment. Please try again.'])
        $save.prop('disabled', false).text('Save payment')
      }, 'json').fail(function () {
        showErrors(['Could not save the payment. Please check your connection and try again.'])
        $save.prop('disabled', false).text('Save payment')
      })
    })

    var first = $.grep(cfg.funds, function (f) { return f.voting })[0] || cfg.funds[0]
    lines.push(newLine(first.id))
    render()
  }

  /* ------------------------------------------------------------ fund types: activate / deactivate */
  function initFundToggle () {
    $(document).on('click', '.pay-fund-toggle', function () {
      var $btn = $(this)
      var token = csrf()
      var data = { id: $btn.data('id') }
      data[token.name] = token.value
      $btn.prop('disabled', true)
      $.post($btn.data('url'), data, function (res) {
        if (res && res.status === 'success') {
          window.location.reload()
        } else {
          $btn.prop('disabled', false)
        }
      }, 'json').fail(function () { $btn.prop('disabled', false) })
    })
  }

  $(function () {
    if ($('#pay-find').length) initSearch($('#pay-find'))
    if ($('#pay-form').length) initPaymentForm($('#pay-form'))
    initFundToggle()
  })
})(jQuery)
