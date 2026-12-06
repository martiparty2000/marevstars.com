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
    'Дете', 'Родител', 'Имейл', 'Група', 'За плащане (€)', 'Статус', 'Месец', 'Дата на плащане', 'Поръчка'
  ];
  const rows = data.rows || [];
  const allRows = [headers].concat(rows);

  sheet.clearContents();
  sheet.getRange(1, 1, allRows.length, headers.length).setValues(allRows);

  // Clean club formatting
  const headerRange = sheet.getRange(1, 1, 1, headers.length);
  headerRange
    .setBackground('#0b2033')
    .setFontColor('#e7bd53')
    .setFontWeight('bold');
  sheet.setFrozenRows(1);
  sheet.autoResizeColumns(1, headers.length);

  // Highlight Paid vs Unpaid in column F (index 6)
  for (let i = 0; i < rows.length; i++) {
    const statusCell = sheet.getRange(i + 2, 6);
    if (rows[i][5] === 'Платено') {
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
