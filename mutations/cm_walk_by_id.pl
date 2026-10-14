# CM_walk_by_id: The incremental walk orders by id alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~ORDER BY timecreated, id",~;
    $to = q~ORDER BY id",~;
}
s/\Q$from\E/$to/;
