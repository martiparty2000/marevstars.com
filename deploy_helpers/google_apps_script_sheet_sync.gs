/**
 * Marev Stars FC — Google Sheet Sync (Dark Club Theme)
 *
 * Attach this script to spreadsheet:
 * https://docs.google.com/spreadsheets/d/1EatlRH_GqvFWjjM_MZynOFghE_ErZlRTyn03p3HjZSk/edit
 *
 * Setup:
 * 1. Open the spreadsheet -> Extensions -> Apps Script.
 * 2. Paste this entire file and save (Ctrl+S).
 * 3. Project Settings -> Script Properties -> verify:
 *    SHEET_SYNC_SECRET = <same secret as GOOGLE_SHEETS_WEBHOOK_SECRET on Render>
 * 4. Deploy -> Manage deployments -> Edit -> Version: New version -> Deploy.
 */
function doPost(e) {
  let data;
  try {
    data = JSON.parse((e && e.postData && e.postData.contents) || '{}');
  } catch (err) {
    return json_({ ok: false, error: 'Invalid JSON payload.' });
  }

  const expectedSecret = PropertiesService.getScriptProperties().getProperty('SHEET_SYNC_SECRET');
  if (!expectedSecret || data.secret !== expectedSecret) {
    return json_({ ok: false, error: 'Unauthorized request.' });
  }

  const ss = data.sheet_id
    ? SpreadsheetApp.openById(data.sheet_id)
    : SpreadsheetApp.getActiveSpreadsheet();
  const sheet = data.tab ? (ss.getSheetByName(data.tab) || ss.insertSheet(data.tab)) : ss.getSheets()[0];

  const headers = data.headers || [
    'Дете', 'Родител', 'Телефон', 'Имейл', 'Група', 'За плащане (€)', 'Статус', 'Месец', 'Дата на плащане', 'Поръчка', 'Разписка'
  ];
  const rawRows = data.rows || [];
  const rows = rawRows.map(function (r) {
    const copy = r.slice();
    if (copy.length > 5 && copy[5] !== '' && copy[5] !== null) {
      const parsed = parseFloat(String(copy[5]).replace(',', '.'));
      if (!isNaN(parsed)) {
        copy[5] = parsed;
      }
    }
    return copy;
  });
  const totalCols = headers.length;
  const allRows = [headers].concat(rows);

  // Paint full visible dark-navy canvas and clear stale values/borders/pink rules
  const clearRows = Math.max(sheet.getMaxRows(), allRows.length + 10);
  const clearCols = Math.max(sheet.getMaxColumns(), 16);
  sheet.clearContents();
  sheet.getRange(1, 1, clearRows, clearCols)
    .setBackground('#071625')
    .setFontColor('#dce8f3')
    .setFontFamily('Roboto')
    .setFontSize(10)
    .setFontWeight('normal')
    .setBorder(false, false, false, false, false, false);

  // Set Plain Text '@' format BEFORE setValues so phones ("088...") & age groups ("8-12") never turn into dates
  sheet.getRange(1, 1, allRows.length, totalCols).setNumberFormat('@');
  if (rows.length > 0) {
    sheet.getRange(2, 6, rows.length, 1).setNumberFormat('0.00" €"');
  }
  sheet.getRange(1, 1, allRows.length, totalCols).setValues(allRows);

  // Balanced column widths & row heights
  const colWidths = [200, 200, 150, 245, 105, 150, 135, 155, 175, 185, 130];
  for (let c = 0; c < Math.min(colWidths.length, totalCols); c++) {
    sheet.setColumnWidth(c + 1, colWidths[c]);
  }
  sheet.setRowHeight(1, 42);
  if (rows.length > 0) {
    sheet.setRowHeights(2, rows.length, 34);
  }

  // Dark executive header bar (row 1)
  sheet.getRange(1, 1, 1, totalCols)
    .setFontFamily('Roboto')
    .setFontSize(10)
    .setBackground('#081929')
    .setFontColor('#e7bd53')
    .setFontWeight('bold')
    .setHorizontalAlignment('center')
    .setVerticalAlignment('middle')
    .setBorder(true, true, true, true, true, false, '#1e3e5c', SpreadsheetApp.BorderStyle.SOLID)
    .setBorder(null, null, true, null, null, null, '#e7bd53', SpreadsheetApp.BorderStyle.SOLID_MEDIUM);
  sheet.setFrozenRows(1);

  if (rows.length > 0) {
    const bodyRange = sheet.getRange(2, 1, rows.length, totalCols);
    bodyRange
      .setFontFamily('Roboto')
      .setFontSize(10)
      .setFontColor('#e6f0f8')
      .setVerticalAlignment('middle')
      .setBorder(true, true, true, true, true, true, '#1e3e5c', SpreadsheetApp.BorderStyle.SOLID);
    sheet.getRange(1, 1, rows.length + 1, totalCols)
      .setBorder(true, true, true, true, null, null, '#2a5378', SpreadsheetApp.BorderStyle.SOLID_MEDIUM);

    const centerCols = Math.max(1, totalCols - 4);
    sheet.getRange(2, 5, rows.length, centerCols).setHorizontalAlignment('center');
    sheet.getRange(2, 1, rows.length, 1).setFontWeight('bold').setFontColor('#ffffff');
    sheet.getRange(2, 6, rows.length, 1).setNumberFormat('0.00" €"').setFontWeight('bold').setFontColor('#f3cd64');
    if (totalCols >= 10) {
      sheet.getRange(2, 10, rows.length, 1).setFontWeight('bold').setFontColor('#9fc0de');
    }
  }

  // Zebra dark rows, dark Paid/Unpaid badges in G (col 7), and bright sky-blue Receipt links in K (col 11)
  for (let i = 0; i < rows.length; i++) {
    const rowIdx = i + 2;
    const zebraBg = i % 2 === 0 ? '#0c2236' : '#102a42';
    sheet.getRange(rowIdx, 1, 1, totalCols).setBackground(zebraBg);

    const statusCell = sheet.getRange(rowIdx, 7);
    if (rows[i][6] === 'Платено') {
      statusCell.setBackground('#133d2c').setFontColor('#8cf2be').setFontWeight('bold');
    } else {
      statusCell.setBackground('#421d24').setFontColor('#ffb8c2').setFontWeight('bold');
    }

    const receiptUrl = rows[i].length > 10 ? String(rows[i][10] || '').trim() : '';
    if (receiptUrl && receiptUrl.indexOf('http') === 0) {
      const richLink = SpreadsheetApp.newRichTextValue()
        .setText('Разписка ↗')
        .setLinkUrl(receiptUrl)
        .setTextStyle(
          SpreadsheetApp.newTextStyle()
            .setForegroundColor('#7cc0ff')
            .setBold(true)
            .setUnderline(true)
            .build()
        )
        .build();
      sheet.getRange(rowIdx, 11).setRichTextValue(richLink).setHorizontalAlignment('center');
    }
  }

  // Replace all conditional format rules cleanly so ONLY dark Paid/Unpaid rules exist on G (col 7)
  const colGRange = sheet.getRange(2, 7, 500, 1);
  const darkPaidRule = SpreadsheetApp.newConditionalFormatRule()
    .whenTextEqualTo('Платено')
    .setBackground('#133d2c')
    .setFontColor('#8cf2be')
    .setBold(true)
    .setRanges([colGRange])
    .build();
  const darkUnpaidRule = SpreadsheetApp.newConditionalFormatRule()
    .whenTextEqualTo('Неплатено')
    .setBackground('#421d24')
    .setFontColor('#ffb8c2')
    .setBold(true)
    .setRanges([colGRange])
    .build();
  sheet.setConditionalFormatRules([darkPaidRule, darkUnpaidRule]);

  // Executive dark accounting summary card (M:N)
  let summary = data.summary || [];
  if (summary.length === 0) {
    let paidCount = 0;
    let unpaidCount = 0;
    let remainingSum = 0;
    let monthTxt = rows.length > 0 ? String(rows[0][7] || '') : '';
    for (let r = 0; r < rows.length; r++) {
      if (rows[r][6] === 'Платено') {
        paidCount++;
      } else {
        unpaidCount++;
        const amt = parseFloat(rows[r][5]);
        if (!isNaN(amt)) remainingSum += amt;
      }
    }
    summary = [
      ['Финансов отчет', monthTxt || 'Текущ месец'],
      ['Записани', rows.length],
      ['Платили', paidCount],
      ['Неплатили', unpaidCount],
      ['Събрана сума (€)', (paidCount * 65).toFixed(2)],
      ['Остават за събиране (€)', remainingSum.toFixed(2)],
    ];
  }

  if (summary.length > 0) {
    // Normalize numeric currency values in summary so Bulgarian locale sheets don't store "0.00" as text
    const formattedSummary = summary.map(function (row, idx) {
      const copy = row.slice();
      if (idx >= 4 && copy.length > 1 && copy[1] !== '' && copy[1] !== null) {
        const parsed = parseFloat(String(copy[1]).replace(',', '.'));
        if (!isNaN(parsed)) {
          copy[1] = parsed;
        }
      }
      return copy;
    });

    sheet.setColumnWidth(12, 36);
    sheet.setColumnWidth(13, 225);
    sheet.setColumnWidth(14, 150);
    const sumRange = sheet.getRange(1, 13, formattedSummary.length, 2);
    sheet.getRange(1, 13, 1, 2).setNumberFormat('@');
    if (formattedSummary.length > 1) {
      sheet.getRange(2, 14, Math.min(3, formattedSummary.length - 1), 1).setNumberFormat('0');
    }
    if (formattedSummary.length > 4) {
      sheet.getRange(5, 14, formattedSummary.length - 4, 1).setNumberFormat('0.00" €"');
    }
    sumRange
      .setValues(formattedSummary)
      .setFontFamily('Roboto')
      .setFontSize(10)
      .setVerticalAlignment('middle')
      .setBorder(true, true, true, true, true, true, '#1e3e5c', SpreadsheetApp.BorderStyle.SOLID)
      .setBorder(true, true, true, true, null, null, '#e7bd53', SpreadsheetApp.BorderStyle.SOLID_MEDIUM);

    sheet.getRange(1, 13, 1, 2)
      .setBackground('#081929')
      .setFontColor('#e7bd53')
      .setFontWeight('bold')
      .setHorizontalAlignment('center')
      .setBorder(null, null, true, null, null, null, '#e7bd53', SpreadsheetApp.BorderStyle.SOLID_MEDIUM);

    if (summary.length > 1) {
      sheet.getRange(2, 13, summary.length - 1, 2)
        .setFontColor('#e6f0f8')
        .setFontWeight('bold');
      sheet.getRange(2, 14, summary.length - 1, 1).setHorizontalAlignment('right');

      for (let s = 1; s < summary.length; s++) {
        const label = String(summary[s][0] || '');
        const cardRow = sheet.getRange(s + 1, 13, 1, 2);
        if (label.indexOf('Събрана') !== -1) {
          cardRow.setBackground('#133d2c').setFontColor('#8cf2be');
        } else if (label.indexOf('Остават') !== -1) {
          cardRow.setBackground('#3b2d10').setFontColor('#f3cd64');
        } else {
          cardRow.setBackground(s % 2 === 1 ? '#0c2236' : '#102a42').setFontColor('#ffffff');
        }
      }
    }
  }

  return json_({ ok: true, rows: rows.length });
}

function json_(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}
