/**
 * Marev Stars FC — Google Sheet Sync (Kids, Parents & Monthly Payments)
 *
 * Attach this script to spreadsheet:
 * https://docs.google.com/spreadsheets/d/1EatlRH_GqvFWjjM_MZynOFghE_ErZlRTyn03p3HjZSk/edit
 *
 * Setup:
 * 1. Open the spreadsheet -> Extensions -> Apps Script.
 * 2. Paste this file and save.
 * 3. Project Settings -> Script Properties -> add:
 *    SHEET_SYNC_SECRET = <any long random secret>
 * 4. Deploy -> New deployment -> Web app:
 *    Execute as: Me
 *    Who has access: Anyone
 * 5. Copy the Web app URL into Render / env var GOOGLE_SHEETS_WEBHOOK_URL
 *    and put the same secret into GOOGLE_SHEETS_WEBHOOK_SECRET.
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
  const rows = data.rows || [];
  const allRows = [headers].concat(rows);

  sheet.clearContents();
  sheet.getRange(1, 1, Math.max(sheet.getLastRow(), rows.length + 10, 50), 14).setBackground(null).setFontColor(null);
  sheet.getRange(1, 1, allRows.length, headers.length).setValues(allRows);

  // Generous balanced column widths & row heights
  const colWidths = [215, 215, 165, 265, 120, 175, 155, 175, 200, 210, 145];
  for (let c = 0; c < Math.min(colWidths.length, headers.length); c++) {
    sheet.setColumnWidth(c + 1, colWidths[c]);
  }
  sheet.setRowHeight(1, 44);
  if (rows.length > 0) {
    sheet.setRowHeights(2, rows.length, 34);
  }

  // Clean executive club formatting
  const totalCols = headers.length;
  const headerRange = sheet.getRange(1, 1, 1, totalCols);
  sheet.setRowHeight(1, 38);
  headerRange
    .setFontFamily('Roboto')
    .setFontSize(10)
    .setBackground('#0b2033')
    .setFontColor('#e7bd53')
    .setFontWeight('bold')
    .setHorizontalAlignment('center')
    .setVerticalAlignment('middle')
    .setBorder(true, true, true, true, true, false, '#0b2033', SpreadsheetApp.BorderStyle.SOLID)
    .setBorder(null, null, true, null, null, null, '#e7bd53', SpreadsheetApp.BorderStyle.SOLID_MEDIUM);
  sheet.setFrozenRows(1);

  if (rows.length > 0) {
    sheet.setRowHeights(2, rows.length, 32);
    const bodyRange = sheet.getRange(2, 1, rows.length, totalCols);
    bodyRange
      .setFontFamily('Roboto')
      .setFontSize(10)
      .setFontColor('#0f1d2e')
      .setVerticalAlignment('middle')
      .setBorder(true, true, true, true, true, true, '#d0dce8', SpreadsheetApp.BorderStyle.SOLID);
    sheet.getRange(1, 1, rows.length + 1, totalCols)
      .setBorder(true, true, true, true, null, null, '#0b2033', SpreadsheetApp.BorderStyle.SOLID_MEDIUM);

    const centerCols = Math.max(1, totalCols - 4);
    sheet.getRange(2, 5, rows.length, centerCols).setHorizontalAlignment('center');
    sheet.getRange(2, 1, rows.length, 1).setFontWeight('bold');
    sheet.getRange(2, 6, rows.length, 1).setNumberFormat('0.00" €"').setFontWeight('bold');
    if (totalCols >= 10) {
      sheet.getRange(2, 10, rows.length, 1).setFontWeight('bold').setFontColor('#334e68');
    }
  }

  // Zebra stripes, Paid/Unpaid badge in G (col 7), and locale-safe RichText links in K (col 11)
  for (let i = 0; i < rows.length; i++) {
    const rowIdx = i + 2;
    const zebraBg = i % 2 === 0 ? '#ffffff' : '#f4f8fc';
    sheet.getRange(rowIdx, 1, 1, totalCols).setBackground(zebraBg);

    const statusCell = sheet.getRange(rowIdx, 7);
    if (rows[i][6] === 'Платено') {
      statusCell.setBackground('#d9f2e4').setFontColor('#145a32').setFontWeight('bold');
    } else {
      statusCell.setBackground('#fbe3e6').setFontColor('#8b1e24').setFontWeight('bold');
    }

    const receiptUrl = rows[i].length > 10 ? String(rows[i][10] || '').trim() : '';
    if (receiptUrl && receiptUrl.indexOf('http') === 0) {
      const richLink = SpreadsheetApp.newRichTextValue()
        .setText('Разписка ↗')
        .setLinkUrl(receiptUrl)
        .setTextStyle(
          SpreadsheetApp.newTextStyle()
            .setForegroundColor('#1659a6')
            .setBold(true)
            .setUnderline(true)
            .build()
        )
        .build();
      sheet.getRange(rowIdx, 11).setRichTextValue(richLink).setHorizontalAlignment('center');
    }
  }

  // Executive accounting summary card (M:N)
  const summary = data.summary || [];
  if (summary.length > 0) {
    sheet.setColumnWidth(12, 36);
    sheet.setColumnWidth(13, 220);
    sheet.setColumnWidth(14, 150);
    const sumRange = sheet.getRange(1, 13, summary.length, 2);
    sumRange
      .setValues(summary)
      .setFontFamily('Roboto')
      .setFontSize(10)
      .setVerticalAlignment('middle')
      .setBorder(true, true, true, true, true, true, '#d0dce8', SpreadsheetApp.BorderStyle.SOLID)
      .setBorder(true, true, true, true, null, null, '#0b2033', SpreadsheetApp.BorderStyle.SOLID_MEDIUM);

    sheet.getRange(1, 13, 1, 2)
      .setBackground('#0b2033')
      .setFontColor('#e7bd53')
      .setFontWeight('bold')
      .setHorizontalAlignment('center')
      .setBorder(null, null, true, null, null, null, '#e7bd53', SpreadsheetApp.BorderStyle.SOLID_MEDIUM);

    if (summary.length > 1) {
      sheet.getRange(2, 13, summary.length - 1, 2)
        .setBackground('#f8fafc')
        .setFontColor('#0b2033')
        .setFontWeight('bold');
      sheet.getRange(2, 14, summary.length - 1, 1).setHorizontalAlignment('right');

      for (let s = 1; s < summary.length; s++) {
        const label = String(summary[s][0] || '');
        const cardRow = sheet.getRange(s + 1, 13, 1, 2);
        if (label.indexOf('Събрана') !== -1) {
          cardRow.setBackground('#d9f2e4').setFontColor('#145a32');
        } else if (label.indexOf('Остават') !== -1) {
          cardRow.setBackground('#fdf6e2').setFontColor('#8a6100');
        } else if (s % 2 === 1) {
          cardRow.setBackground('#ffffff');
        }
      }
    }
  }

  return json_({ ok: true, rows: rows.length });
}

function json_(value) {
  return ContentService
    .createTextOutput(JSON.stringify(value))
    .setMimeType(ContentService.MimeType.JSON);
}
