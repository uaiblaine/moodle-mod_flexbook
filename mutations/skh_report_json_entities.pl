# SKH_report_json_entities: The report's items are printed with entities the textarea decodes.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~json_encode($allitems, $jsonflags)~;
    $to = q~json_encode($allitems)~;
}
s/\Q$from\E/$to/;
