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

  // Clean club formatting
  const headerRange = sheet.getRange(1, 1, 1, headers.length);
  headerRange
    .setBackground('#0b2033')
    .setFontColor('#e7bd53')
    .setFontWeight('bold')
    .setHorizontalAlignment('center')
    .setVerticalAlignment('middle');
  sheet.setFrozenRows(1);

  if (rows.length > 0) {
    const bodyRange = sheet.getRange(2, 1, rows.length, headers.length);
    bodyRange.setVerticalAlignment('middle');
    const centerCols = Math.max(1, headers.length - 4);
    sheet.getRange(2, 5, rows.length, centerCols).setHorizontalAlignment('center');
  }

  // Highlight Paid vs Unpaid in column G (index 7)
  for (let i = 0; i < rows.length; i++) {
    const statusCell = sheet.getRange(i + 2, 7);
    if (rows[i][6] === 'Платено') {
      statusCell.setBackground('#d9f2e4').setFontColor('#145a32').setFontWeight('bold');
    } else {
      statusCell.setBackground('#fbe3e6').setFontColor('#8b1e24').setFontWeight('bold');
    }
  }

  return json_({ ok: true, rows: rows.length });
}

function json_(value) {
  return ContentService
    .createTextOutput(JSON.stringify(value))
    .setMimeType(ContentService.MimeType.JSON);
}
