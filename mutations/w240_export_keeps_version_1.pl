# W240_export_keeps_version_1: an export still says it may be escaped.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~'version' => self::PACK_VERSION~;
    $to = q~'version' => 1~;
}
s/\Q$from\E/$to/;
