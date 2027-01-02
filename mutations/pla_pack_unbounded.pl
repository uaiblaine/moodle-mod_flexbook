# PLA_pack_unbounded: A pack of any size is unpacked.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        self::require_pack_within_limits($file, $packer);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
