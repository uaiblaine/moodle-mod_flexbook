# DE_cmid_any_module: --cmid accepts the course module of another activity type.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (!get_coursemodule_from_id('flexbook', $cmid, 0, false, IGNORE_MISSING)) {~;
    $to = q~if (!get_coursemodule_from_id('', $cmid, 0, false, IGNORE_MISSING)) {~;
}
s/\Q$from\E/$to/;
