# JS_CELL_ACTION: the report's delete icon draws with position-absolute again, which the report strips.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~iv-report-cell-action delete-cell~;
    $to = q~position-absolute delete-cell~;
}
s/\Q$from\E/$to/;
