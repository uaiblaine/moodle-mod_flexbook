# BH_pack_contentbank_kept_on_failure: a failed pack import keeps the content bank entries it created.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        self::discard_pack_content($contentids, \context_course::instance($courseid));~;
    $to = q~        $contentids = $contentids;~;
}
s/\Q$from\E/$to/;
