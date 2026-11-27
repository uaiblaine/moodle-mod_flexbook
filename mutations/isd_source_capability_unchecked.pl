# ISD_source_capability_unchecked: the source activity of a paste is not asked for the edit capability.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        require_capability('mod/flexbook:edit', $sourcecontext);
        return [$sourcecm, $sourcecontext];~;
    $to = q~        return [$sourcecm, $sourcecontext];~;
}
s/\Q$from\E/$to/;
