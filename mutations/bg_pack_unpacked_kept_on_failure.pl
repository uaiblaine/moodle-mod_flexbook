# BG_pack_unpacked_kept_on_failure: the unpacked files are only removed when the import succeeds.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            self::discard_drafts([$unpackedid]);
            self::discard_drafts($videodrafts);
        }
~;
    $to = q~            self::discard_drafts($videodrafts);
        }
        self::discard_drafts([$unpackedid]);
~;
}
s/\Q$from\E/$to/;
