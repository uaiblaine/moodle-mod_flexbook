# RSD_forget_reaches_named_rows: A privacy erasure handed course module 0 deletes the cursor and the watermarks.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$where . ' AND userid > 0'~;
    $to = q~$where~;
}
s/\Q$from\E/$to/;
