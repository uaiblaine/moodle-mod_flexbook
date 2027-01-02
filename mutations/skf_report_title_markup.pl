# SKF_report_title_markup: The interaction's title is markup in its report's dialogue.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~escapeHtml(plainText(theAnnotation.formattedtitle))~;
    $to = q~theAnnotation.formattedtitle~;
}
s/\Q$from\E/$to/;
