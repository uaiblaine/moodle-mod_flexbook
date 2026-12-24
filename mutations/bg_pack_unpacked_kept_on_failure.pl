# BG_pack_unpacked_kept_on_failure: the unpacked area is only removed when the import succeeds.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        } finally {
            $fs->delete_area_files($contextid, 'mod_flexbook', 'unpacked', $module);
            self::discard_drafts($videodrafts);
        }~;
    $to = q~        } finally {
            self::discard_drafts($videodrafts);
        }
        $fs->delete_area_files($contextid, 'mod_flexbook', 'unpacked', $module);~;
}
s/\Q$from\E/$to/;
