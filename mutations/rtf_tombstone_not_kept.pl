# RTF_tombstone_not_kept: The merge drops the tombstone, so the next merge has nothing to weigh.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    $details[$id] = $tombstones[$id];
                    $cleared[$id] = true;~;
    $to = q~                    $cleared[$id] = true;~;
}
s/\Q$from\E/$to/;
