# AJ_preview_for_anyone: Anyone asking for preview gets it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return has_capability('mod/flexbook:edit', $context)
            || has_capability('mod/flexbook:viewreport', $context)~;
    $to = q~        return true
            || has_capability('mod/flexbook:viewreport', $context)~;
}
s/\Q$from\E/$to/;
