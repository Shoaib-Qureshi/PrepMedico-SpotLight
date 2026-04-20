/**
 * HASHTAG FILTER FOR GOOGLE SHEETS
 *
 * This script extracts ONLY hashtags that match your allowed list,
 * removing all other content and non-matching hashtags.
 *
 * HOW TO USE:
 * 1. Open your Google Sheet
 * 2. Go to Extensions > Apps Script
 * 3. Delete any existing code and paste this entire script
 * 4. Save the project (Ctrl+S or Cmd+S)
 * 5. Refresh your Google Sheet
 * 6. Use the menu "🏷️ Hashtag Filter" to process data
 *
 * TO ADD NEW TAGS:
 * - Use the menu "🏷️ Hashtag Filter" > "⚙️ Manage Allowed Tags"
 * - Add new tags in Column A of the "Allowed Tags" sheet tab
 * - No code changes needed!
 */

// ============ CONFIGURATION ============

// Seed tags — used to pre-populate the "Allowed Tags" sheet on first run only.
// After first setup, manage tags directly in the "Allowed Tags" sheet tab.
const ALLOWED_TAGS = [
  "1-1_mentoring",
  "FRCOphth",
  "FRCOphth_Part_1_Written",
  "FRCOphth_Part_2_Written",
  "FRCOphth_Refraction_Certificate",
  "FRCOphth_Part2_3_viva",
  "FRCS",
  "FRCS_Weekend_Viva_Sessions",
  "FRCS_RR",
  "FRCS_VASC",
  "Library_Subscription",
  "Mock_viva",
  "SCFHS",
  "FEBS"
];

// Column B is where captions/tags are pasted and where filtered output is written
const TARGET_COLUMN = 2;

// Set to true if you want hashtags separated by spaces, false for new lines
const SEPARATE_BY_SPACE = true;

// Set the starting row (to skip headers)
const START_ROW = 2;

// Name of the config sheet tab
const CONFIG_SHEET_NAME = 'Allowed Tags';

// ========================================

/**
 * Gets or creates the "Allowed Tags" config sheet.
 * Pre-populates with ALLOWED_TAGS seed list on first creation.
 */
function getOrCreateConfigSheet() {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  let configSheet = ss.getSheetByName(CONFIG_SHEET_NAME);

  if (!configSheet) {
    configSheet = ss.insertSheet(CONFIG_SHEET_NAME);
    configSheet.getRange('A1').setValue('Tag').setFontWeight('bold');
    const tagRows = ALLOWED_TAGS.map(tag => [tag]);
    configSheet.getRange(2, 1, tagRows.length, 1).setValues(tagRows);
    configSheet.setColumnWidth(1, 280);
    ss.toast(
      'Created "Allowed Tags" sheet with ' + ALLOWED_TAGS.length + ' seed tags. Add or remove tags in Column A.',
      '✅ Config Sheet Ready',
      6
    );
  }

  return configSheet;
}

/**
 * Reads allowed tags from the config sheet.
 * Falls back to ALLOWED_TAGS constant if the sheet is empty.
 */
function getAllowedTagsFromSheet() {
  const configSheet = getOrCreateConfigSheet();
  const lastRow = configSheet.getLastRow();

  if (lastRow < 2) return ALLOWED_TAGS;

  const values = configSheet.getRange(2, 1, lastRow - 1, 1).getValues();
  return values
    .map(row => String(row[0]).trim())
    .filter(tag => tag.length > 0);
}

/**
 * Normalizes text for comparison (removes spaces, hyphens, underscores, converts to lowercase)
 */
function normalizeForComparison(text) {
  return text
    .toLowerCase()
    .replace(/[\s\-_]/g, '')
    .replace(/[^a-z0-9]/g, '');
}

/**
 * Creates a lookup map of allowed tags in various formats.
 * Reads from the "Allowed Tags" config sheet dynamically.
 */
function getAllowedTagsMap() {
  const tagMap = new Map();
  const tags = getAllowedTagsFromSheet();

  tags.forEach(tag => {
    const normalized = normalizeForComparison(tag);
    tagMap.set(normalized, tag);

    const hashtagVersion = tag.replace(/[\s\-]/g, '');
    const normalizedHashtag = normalizeForComparison(hashtagVersion);
    if (!tagMap.has(normalizedHashtag)) {
      tagMap.set(normalizedHashtag, tag);
    }
  });

  return tagMap;
}

/**
 * Extracts and filters hashtags from text, keeping only allowed ones.
 */
function extractAllowedHashtags(text) {
  if (!text || typeof text !== 'string') return '';

  const allowedTagsMap = getAllowedTagsMap();
  const hashtagRegex = /#[A-Za-z0-9_\-]+/g;
  const foundHashtags = text.match(hashtagRegex);

  if (!foundHashtags || foundHashtags.length === 0) return '';

  const matchedTags = [];
  const addedTags = new Set();

  foundHashtags.forEach(hashtag => {
    const tagWithoutHash = hashtag.substring(1);
    const normalized = normalizeForComparison(tagWithoutHash);

    if (allowedTagsMap.has(normalized) && !addedTags.has(normalized)) {
      const originalTag = allowedTagsMap.get(normalized);
      const formattedHashtag = '#' + originalTag.replace(/[\s]/g, '');
      matchedTags.push(formattedHashtag);
      addedTags.add(normalized);
    }
  });

  return SEPARATE_BY_SPACE ? matchedTags.join(' ') : matchedTags.join('\n');
}

/**
 * Automatically triggers when any cell is edited.
 * - On the main data sheet: re-processes Column B for that row automatically
 * - On the "Allowed Tags" config sheet: shows a reminder toast
 */
function onEdit(e) {
  const sheet = e.source.getActiveSheet();
  const sheetName = sheet.getName();
  const range = e.range;
  const row = range.getRow();

  // Config sheet edited — remind user to reprocess
  if (sheetName === CONFIG_SHEET_NAME) {
    if (row >= 2) {
      SpreadsheetApp.getActiveSpreadsheet().toast(
        "Tag list updated. Run '📋 Process All Data' to reapply to existing rows.",
        '🏷️ Allowed Tags Changed',
        6
      );
    }
    return;
  }

  // Main data sheet: re-process Column B for the edited row
  if (row >= START_ROW) {
    const tagCell = sheet.getRange(row, TARGET_COLUMN);
    const value = tagCell.getValue();

    if (value && typeof value === 'string' && value.includes('#')) {
      const filteredHashtags = extractAllowedHashtags(value);
      tagCell.setValue(filteredHashtags);
    }
  }
}

/**
 * Process all existing data in the target column.
 * Run this manually after adding new tags to the "Allowed Tags" sheet.
 */
function processAllExistingData() {
  const sheet = SpreadsheetApp.getActiveSpreadsheet().getActiveSheet();

  if (sheet.getName() === CONFIG_SHEET_NAME) {
    SpreadsheetApp.getUi().alert('Please switch to your main data sheet first, then run this again.');
    return;
  }

  const lastRow = sheet.getLastRow();

  if (lastRow < START_ROW) {
    SpreadsheetApp.getUi().alert('No data found to process.');
    return;
  }

  const range = sheet.getRange(START_ROW, TARGET_COLUMN, lastRow - START_ROW + 1, 1);
  const values = range.getValues();

  let processedCount = 0;
  const processedValues = values.map(row => {
    const cellValue = row[0];
    if (cellValue && typeof cellValue === 'string') {
      processedCount++;
      return [extractAllowedHashtags(cellValue)];
    }
    return [cellValue];
  });

  range.setValues(processedValues);
  SpreadsheetApp.getUi().alert('✅ Processed ' + processedCount + ' rows!\n\nOnly hashtags matching your allowed list were kept.');
}

/**
 * Process a specific column (run from menu)
 */
function processSpecificColumn() {
  const ui = SpreadsheetApp.getUi();
  const response = ui.prompt(
    'Process Column',
    'Enter the column letter (e.g., A, B, C):',
    ui.ButtonSet.OK_CANCEL
  );

  if (response.getSelectedButton() === ui.Button.OK) {
    const columnLetter = response.getResponseText().toUpperCase().trim();
    const columnNumber = columnLetterToNumber(columnLetter);

    if (columnNumber > 0) {
      processColumn(columnNumber);
    } else {
      ui.alert('Invalid column letter. Please enter a valid column (A-Z).');
    }
  }
}

/**
 * Convert column letter to number
 */
function columnLetterToNumber(letter) {
  let column = 0;
  for (let i = 0; i < letter.length; i++) {
    column = column * 26 + letter.charCodeAt(i) - 64;
  }
  return column;
}

/**
 * Process a specific column by number
 */
function processColumn(colNumber) {
  const sheet = SpreadsheetApp.getActiveSpreadsheet().getActiveSheet();
  const lastRow = sheet.getLastRow();

  if (lastRow < START_ROW) {
    SpreadsheetApp.getUi().alert('No data found to process.');
    return;
  }

  const range = sheet.getRange(START_ROW, colNumber, lastRow - START_ROW + 1, 1);
  const values = range.getValues();

  const processedValues = values.map(row => {
    const cellValue = row[0];
    if (cellValue && typeof cellValue === 'string') {
      return [extractAllowedHashtags(cellValue)];
    }
    return [cellValue];
  });

  range.setValues(processedValues);
  SpreadsheetApp.getUi().alert('✅ Column processed successfully!\n\nOnly allowed hashtags were kept.');
}

/**
 * Opens (or creates) the "Allowed Tags" config sheet and activates it
 */
function manageAllowedTags() {
  const configSheet = getOrCreateConfigSheet();
  SpreadsheetApp.getActiveSpreadsheet().setActiveSheet(configSheet);
}

/**
 * Shows the current allowed tags list in a dialog
 */
function showAllowedTags() {
  const ui = SpreadsheetApp.getUi();
  const tags = getAllowedTagsFromSheet();
  const tagList = tags.map((tag, index) => (index + 1) + '. ' + tag).join('\n');

  ui.alert(
    '📋 Allowed Tags (' + tags.length + ' total)',
    'Only these hashtags will be kept:\n\n' + tagList + '\n\n' +
    'To add/remove tags, use the "⚙️ Manage Allowed Tags" menu item.',
    ui.ButtonSet.OK
  );
}

/**
 * Test the filter with a sample text
 */
function testFilter() {
  const ui = SpreadsheetApp.getUi();
  const response = ui.prompt(
    'Test Hashtag Filter',
    'Enter text with hashtags to test:',
    ui.ButtonSet.OK_CANCEL
  );

  if (response.getSelectedButton() === ui.Button.OK) {
    const testText = response.getResponseText();
    const result = extractAllowedHashtags(testText);

    ui.alert(
      'Test Result',
      'Input:\n' + testText + '\n\n' +
      'Output (filtered):\n' + (result || '(No matching hashtags found)'),
      ui.ButtonSet.OK
    );
  }
}

/**
 * Creates a custom menu in Google Sheets
 */
function onOpen() {
  const ui = SpreadsheetApp.getUi();
  ui.createMenu('🏷️ Hashtag Filter')
    .addItem('📋 Process All Data in Target Column', 'processAllExistingData')
    .addItem('📊 Process Specific Column...', 'processSpecificColumn')
    .addSeparator()
    .addItem('⚙️ Manage Allowed Tags', 'manageAllowedTags')
    .addItem('📝 View Allowed Tags', 'showAllowedTags')
    .addItem('🧪 Test Filter', 'testFilter')
    .addSeparator()
    .addItem('ℹ️ About', 'showAbout')
    .addToUi();
}

/**
 * Shows information about the script
 */
function showAbout() {
  const ui = SpreadsheetApp.getUi();
  const tags = getAllowedTagsFromSheet();
  ui.alert(
    'Hashtag Filter',
    'This script filters hashtags based on your allowed list.\n\n' +
    '• Auto-processes tags column when any row is edited\n' +
    '• Manage allowed tags in the "Allowed Tags" sheet tab\n' +
    '• Only keeps hashtags that match your allowed list\n' +
    '• Removes all other content and non-matching hashtags\n\n' +
    'Allowed tags: ' + tags.length + ' tags configured\n\n' +
    'Created for PrepMedico',
    ui.ButtonSet.OK
  );
}

/**
 * Convert column number to letter
 */
function numberToColumnLetter(num) {
  let letter = '';
  while (num > 0) {
    let remainder = (num - 1) % 26;
    letter = String.fromCharCode(65 + remainder) + letter;
    num = Math.floor((num - 1) / 26);
  }
  return letter;
}
