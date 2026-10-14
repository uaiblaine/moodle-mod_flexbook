# AG_pluginfile_any_area: pluginfile serves an area it does not list.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    $kind = flexbook_servable_fileareas()[$filearea] ?? null;~;
    $to = q~    $kind = flexbook_servable_fileareas()[$filearea] ?? 'item';~;
}
s/\Q$from\E/$to/;
