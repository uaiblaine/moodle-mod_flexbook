# AU_import_copy_by_posted_course: Pasting decides the content bank copy from the posted source course.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                && !\\ivplugin_contentbank\\main::content_in_course_scope((int) $item->contentid, (int) $tocourse)~;
    $to = q~                && $fromcourse != $tocourse~;
}
s/\Q$from\E/$to/;
