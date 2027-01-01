# SKJ_editor_json_entities: The editor's items are printed with entities the textarea decodes.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~json_encode($items, $jsonflags)~;
    $to = q~json_encode($items)~;
}
s/\Q$from\E/$to/;
