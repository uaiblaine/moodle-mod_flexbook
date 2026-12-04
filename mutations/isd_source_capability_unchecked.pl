# ISD_source_capability_unchecked: the source activity of a paste is not asked for the edit capability.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        require_capability('mod/flexbook:edit', $sourcecontext);
        $sourcecourse = get_course($sourcecm->course);~;
    $to = q~        $sourcecourse = get_course($sourcecm->course);~;
}
s/\Q$from\E/$to/;
