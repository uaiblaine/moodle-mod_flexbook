# CUH_unmark_tombstone_undated: The un-mark's tombstone carries no time.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    'timedeleted' => time() * 1000,
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
