<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Generate a minimal DOCX fixture for the import suite.
 * CLI: php tools/hw-generate-import-docx-fixture.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "ZipArchive required\n");
    exit(1);
}

$out = dirname(__DIR__) . '/tests/import/fixtures/messy-named-sections.docx';

$document = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:p><w:pPr><w:pStyle w:val="Title"/></w:pPr><w:r><w:t>Harbor Ink</w:t></w:r></w:p>
    <w:p><w:r><w:t>Prologue</w:t></w:r></w:p>
    <w:p><w:r><w:t>Before the tide rose, the quills slept in dry drawers along the harbor wall.</w:t></w:r></w:p>
    <w:p><w:r><w:t>Chapter 1: Soft Bargains</w:t></w:r></w:p>
    <w:p><w:r><w:t>Len offered salt and silence for a page that would not smear in the rain.</w:t></w:r></w:p>
    <w:p><w:r><w:t>Epilogue</w:t></w:r></w:p>
    <w:p><w:r><w:t>Years later the ledger sold for less than the first honest wick.</w:t></w:r></w:p>
  </w:body>
</w:document>
XML;

$content_types = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
</Types>
XML;

$rels = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>
XML;

@unlink($out);
$zip = new ZipArchive();
if ($zip->open($out, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "Cannot create {$out}\n");
    exit(1);
}
$zip->addFromString('[Content_Types].xml', $content_types);
$zip->addFromString('_rels/.rels', $rels);
$zip->addFromString('word/document.xml', $document);
$zip->close();

echo "wrote {$out}\n";
