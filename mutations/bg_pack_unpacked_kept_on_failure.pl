# BG_pack_unpacked_kept_on_failure: the unpacked files stay in the importer's drafts.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            self::discard_drafts([$unpackedid]);~;
    $to = q~            $unpackedid = 0;~;
}
s/\Q$from\E/$to/;
