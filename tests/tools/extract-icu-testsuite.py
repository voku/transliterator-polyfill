"""
Extracts the test vectors of ICU4C's transliterator tests (transtst.cpp, transapi.cpp, cpdtrtst.cpp, jamotest.cpp)
into icu-vectors.raw.json and lists what it skips in icu-vectors-skipped.json.

    python3 tests/tools/extract-icu-testsuite.py /path/to/icu/icu4c/source/test/intltest/ /output/dir/

The extraction is written per ICU test (escapes, loops and data arrays resolved by hand), so check its output
against ext-intl before it replaces tests/fixtures/icu-testsuite/vectors.json: every vector there gives the
expected output with ICU 74.2.
"""
import json, re, sys, unicodedata

SRC = sys.argv[1].rstrip('/') + '/' if len(sys.argv) > 1 else 'icu/icu4c/source/test/intltest/'
OUT = sys.argv[2].rstrip('/') + '/' if len(sys.argv) > 2 else './'

LINES = {}
def lines(f):
    if f not in LINES:
        with open(SRC + f, encoding='utf-8') as fh:
            LINES[f] = fh.read().split('\n')
    return LINES[f]

# ---------- C literal decoding ----------
def c(x):
    """Decode C string-literal escapes of the raw literal content (as pasted from source)."""
    out = []
    i = 0
    while i < len(x):
        ch = x[i]
        if ch == '\\' and i + 1 < len(x):
            n = x[i+1]
            m = {'n': '\n', 'r': '\r', 't': '\t', '\\': '\\', '"': '"', "'": "'", '0': '\0', 'a': '\a', 'b': '\b', 'f': '\f', 'v': '\v', '?': '?'}
            if n in m:
                out.append(m[n]); i += 2; continue
            raise ValueError('unhandled C escape in %r' % x)
        out.append(ch); i += 1
    return ''.join(out)

HEX = '0123456789abcdefABCDEF'
def icu_unescape(s):
    """ICU UnicodeString::unescape() / u_unescapeAt semantics (subset used by tests)."""
    out = []
    i = 0
    C_ESC = {'a': '\a', 'b': '\b', 'e': '\x1b', 'f': '\f', 'n': '\n', 'r': '\r', 't': '\t', 'v': '\v'}
    while i < len(s):
        ch = s[i]
        if ch != '\\':
            out.append(ch); i += 1; continue
        i += 1
        if i >= len(s):
            raise ValueError('trailing backslash')
        n = s[i]
        if n == 'u' or n == 'U' or n == 'x':
            if n == 'u':
                mn, mx = 4, 4; i += 1; braces = False
            elif n == 'U':
                mn, mx = 8, 8; i += 1; braces = False
            else:
                i += 1
                if i < len(s) and s[i] == '{':
                    braces = True; i += 1; mn, mx = 1, 8
                else:
                    braces = False; mn, mx = 1, 2
            j = i
            while j < len(s) and j - i < mx and s[j] in HEX:
                j += 1
            if j - i < mn:
                raise ValueError('bad escape in %r' % s)
            cp = int(s[i:j], 16)
            i = j
            if braces:
                assert s[i] == '}'; i += 1
            # combine surrogate pairs
            if 0xD800 <= cp <= 0xDBFF and s[i:i+2] == '\\u':
                lo = int(s[i+2:i+6], 16)
                if 0xDC00 <= lo <= 0xDFFF:
                    cp = 0x10000 + ((cp - 0xD800) << 10) + (lo - 0xDC00)
                    i += 6
            out.append(chr(cp))
        elif n in '01234567':
            j = i
            while j < len(s) and j - i < 3 and s[j] in '01234567':
                j += 1
            out.append(chr(int(s[i:j], 8))); i = j
        elif n in C_ESC:
            out.append(C_ESC[n]); i += 1
        else:
            out.append(n); i += 1   # unknown escape: the char itself (e.g. \N -> N, \\ -> \)
    return ''.join(out)

def u(x):
    """CharsToUnicodeString(x) == UnicodeString(x, -1, US_INV).unescape().
    x is a Python non-raw literal copied verbatim from the C++ source (same escape rules)."""
    return icu_unescape(x)

# ---------- C array parser ----------
def parse_array(f, start_line, marker):
    L = lines(f)
    i = start_line - 1
    while marker not in L[i]:
        i += 1
    first = i + 1  # 1-based
    text = L[i][L[i].index(marker) + len(marker):]
    text = text[text.index('{') + 1:] if '{' in text else text
    j = i + 1
    while True:
        if L[j].strip().startswith('};'):
            break
        text += '\n' + L[j]
        j += 1
    return tokenize(text), first

def tokenize(text):
    items = []
    cur = None  # list of literal pieces or 'NULL'
    i = 0
    while i < len(text):
        if text.startswith('//', i):
            i = text.index('\n', i) if '\n' in text[i:] else len(text); continue
        if text.startswith('/*', i):
            i = text.index('*/', i) + 2; continue
        ch = text[i]
        if ch == '"':
            j = i + 1
            while text[j] != '"':
                j += 2 if text[j] == '\\' else 1
            lit = c(text[i+1:j])
            if cur is None:
                cur = []
            cur.append(lit)
            i = j + 1; continue
        if text.startswith('nullptr', i):
            cur = 'NULL'; i += 7; continue
        if ch == ',':
            items.append(None if cur == 'NULL' else ''.join(cur)); cur = None; i += 1; continue
        if ch in ' \t\n\r{}':
            i += 1; continue
        raise ValueError('unexpected %r near %r' % (ch, text[i:i+40]))
    if cur is not None:
        items.append(None if cur == 'NULL' else ''.join(cur))
    return items

# ---------- entries ----------
E = []
S = []
def add(file, test, line, kind, spec, direction, inp, exp, note=None, **extra):
    d = {'file': file, 'test': test, 'line': line, 'kind': kind, 'spec': spec,
         'direction': direction, 'input': inp, 'expected': exp}
    if note:
        d['note'] = note
    d.update(extra)
    E.append(d)

def skip(file, test, line, reason):
    S.append({'file': file, 'test': test, 'line': line, 'reason': reason})

T = 'transtst.cpp'
F, R = 'forward', 'reverse'

# TestSimpleRules
add(T, 'TestSimpleRules', 314, 'rules', c("ab>x|y;") + c("yc>z"), F, "eabcd", "exzd")
add(T, 'TestSimpleRules', 330, 'rules', "ab>x|yzacw;" + "za>q;" + "qc>r;" + "cw>n", F, "ab", "xyqn")
add(T, 'TestSimpleRules', 357, 'rules',
    "$dummy=" + chr(0xE100) + ";" "$vowel=[aeiouAEIOU];" "$lu=[:Lu:];" "$vowel } $lu > '!';" "$vowel > '&';" "'!' { $lu > '^';" "$lu > '*';" "a > ERROR",
    F, "abcdefgABCDEFGU", "&bcd&fg!^**!^*&", note="rule text contains a literal U+E100 char (appended as char16_t)")

# TestInlineSet
add(T, 'TestInlineSet', 365, 'rules', "{ [:Ll:] } x > y; [:Ll:] > z;", F, "aAbxq", "zAyzz")
add(T, 'TestInlineSet', 366, 'rules', "a[0-9]b > qrs", F, "1a7b9", "1qrs9")
add(T, 'TestInlineSet', 368, 'rules', "$digit = [0-9];" "$alpha = [a-zA-Z];" "$alphanumeric = [$digit $alpha];" "$special = [^$alphanumeric];" "$alphanumeric > '-';" "$special > '*';",
    F, "thx-1138", "---*----")

# TestRuleBasedInverse
RBI = ("abc>zyx;" "ab>yz;" "bc>zx;" "ca>xy;" "a>x;" "b>y;" "c>z;" "abc<zyx;" "ab<yz;" "bc<zx;" "ca<xy;" "a<x;" "b<y;" "c<z;")
for a, b in [("a", "x"), ("abcacab", "zyxxxyy"), ("caccb", "xyzzy")]:
    add(T, 'TestRuleBasedInverse', 429, 'rules', RBI, F, a, b)
    add(T, 'TestRuleBasedInverse', 430, 'rules', RBI, R, b, a)

# TestKeyboard*
for ln, t in [(464, 'TestKeyboard'), (499, 'TestKeyboard2'), (533, 'TestKeyboard3')]:
    skip(T, t, ln, 'incremental keyboard transliteration (transliterate(text, UTransPosition, insertion) + finishTransliteration)')

# TestCompoundKana
add(T, 'TestCompoundKana', 615, 'id', "Latin-Hiragana;Hiragana-Latin", F, "aaaaa", "aaaaa")

# TestCompoundHex
add(T, 'TestCompoundHex', 637, 'id', "Any-Hex", F, "01", c(r"\\u0030\\u0031"), note="expected is literal backslash-u text (UnicodeString(x, \"\") does not unescape)")
add(T, 'TestCompoundHex', 639, 'id', "Hex-Any", F, c(r"\\u0030\\u0031"), "01", note="input is literal backslash-u text")
add(T, 'TestCompoundHex', 643, 'id', "Any-Hex;Hex-Any", F, "abcde", "abcde", note="test builds CompoundTransliterator from {Any-Hex, Hex-Any} instances; expressed as compound ID")
add(T, 'TestCompoundHex', 648, 'id', "Hex-Any;Any-Hex", F, c(r"\\u0061\\u0062\\u0063\\u0064\\u0065"), c(r"\\u0061\\u0062\\u0063\\u0064\\u0065"),
    note="test builds CompoundTransliterator from {Hex-Any, Any-Hex}; input = Any-Hex('abcde') computed by the test (literal backslash-u text)")

skip(T, 'TestFiltering', 695, 'custom C++ UnicodeFilter subclass set via adoptFilter (Any-Hex excluding c)')

# TestAnchors
add(T, 'TestAnchors', 715, 'rules', "^a  > 0; a$ > 2 ; a > 1;", F, "aaa", "012")
add(T, 'TestAnchors', 718, 'rules', "$s=[z$]; $s{a>0; a}$s>2; a>1;", F, "aaa", "012")
add(T, 'TestAnchors', 721, 'rules', "^ab  > 01 ;" " ab  > |8 ;" "  b  > k ;" " 8x$ > 45 ;" " 8x  > 77 ;", F, "ababbabxabx", "018k7745")
add(T, 'TestAnchors', 729, 'rules', "$s = [z$] ;" "$s{ab    > 01 ;" "   ab    > |8 ;" "    b    > k ;" "   8x}$s > 45 ;" "   8x    > 77 ;", F, "abzababbabxzabxabx", "01z018k45z01x45")

# TestPatternQuoting
add(T, 'TestPatternQuoting', 760, 'rules', chr(0x4E01) + ">'[male adult]'", F, chr(0x4E01), "[male adult]")

# TestJ277
GL = "Greek-Latin; NFD; [:M:]Remove; NFC"
syn = "\u03C3\u03C5\u03BD"; sayn = "\u03C3\u03B1\u03C5\u03BD"
add(T, 'TestJ277', 790, 'id', GL, F, syn, "syn")
add(T, 'TestJ277', 795, 'id', GL, F, sayn, "saun")
MINI = ("$alpha   = \\u03B1;" "$nu      = \\u03BD;" "$sigma   = \\u03C3;" "$ypsilon = \\u03C5;" "$vowel   = [aeiouAEIOU$alpha$ypsilon];" "s <>           $sigma;" "a <>           $alpha;" "u <>  $vowel { $ypsilon;" "y <>           $ypsilon;" "n <>           $nu;")
add(T, 'TestJ277', 812, 'rules', MINI, R, syn, "syn", note="createFromRules(..., UTRANS_REVERSE); rule text keeps \\uXXXX escapes for the rule parser")
add(T, 'TestJ277', 813, 'rules', MINI, R, sayn, "saun", note="createFromRules(..., UTRANS_REVERSE); rule text keeps \\uXXXX escapes for the rule parser")

# TestJ243
add(T, 'TestJ243', 859, 'id', "Hex-Any", F, c(r"\\u0041+\\U00000042,U+0043uU+0044z"), "A+B,CuDz", note="input is literal escape text")

# TestSegments
add(T, 'TestSegments', 938, 'rules', "([a-z]) '.' ([0-9]) > $2 '-' $1", F, "abc.123.xyz.456", "ab1-c23.xy4-z56")
add(T, 'TestSegments', 938, 'rules', "(([a-z])([0-9])) > $1 '.' $2 '.' $3;", F, "a1 b2", "a1.a.1 b2.b.2")
# TestCursorOffset
add(T, 'TestCursorOffset', 970, 'rules', "pre {alpha} post > | @ ALPHA ;" "eALPHA > beta ;" "pre {beta} post > BETA @@ | ;" "post > xyz", F, "prealphapost prebetapost", "prbetaxyz preBETApost")
# TestArbitraryVariableValues
add(T, 'TestArbitraryVariableValues', 1011, 'rules',
    "$abe = ab;" "$pat = x[yY]z;" "$ll  = [a-z];" "$llZ = [$ll];" "$llY = [$ll Y];" "$emp = ;" "$abe > ABE;" "$pat > END;" "$llZ > 1;" "$llY > 2;" "7$emp 8 > 9;" "",
    F, "ab xYzxyz stY78", "ABE ENDEND 1129")
# TestPositionHandling
for k in range(3):
    skip(T, 'TestPositionHandling', 1070, 'transliterate(text, UTransPosition) with contextStart/contextLimit/start/limit (case %d)' % (k + 1))

# TestHiraganaKatakana
h1, k1 = u("\\u3042\\u3090\\u3099\\u3092\\u3050"), u("\\u30A2\\u30F8\\u30F2\\u30B0")
h2, k2 = u("\\u307C\\u3051\\u3060\\u3042\\u3093\\u30FC"), u("\\u30DC\\u30F6\\u30C0\\u30FC\\u30F3\\u30FC")
add(T, 'TestHiraganaKatakana', 1117, 'id', "Hiragana-Katakana", F, h1, k1)
add(T, 'TestHiraganaKatakana', 1118, 'id', "Katakana-Hiragana", F, k1, h1)
add(T, 'TestHiraganaKatakana', 1114, 'id', "Katakana-Hiragana", F, k2, h2)

# TestCopyJ476
add(T, 'TestCopyJ476', 1144, 'rules', "a>A;b>B;'foo'+>'bar'", F, "abcfoofoo", "ABcbar")
add(T, 'TestCopyJ476', 1147, 'rules', "a>A;b>B;'foo'+>'bar'", F, "abcfoofoo", "ABcbar", note="clone() of the rule-based transliterator")

# TestInterIndic
add(T, 'TestInterIndic', 1170, 'id', "Devanagari-Gujarati", F, u("\\u0901\\u090B\\u0925"), u("\\u0A81\\u0A8B\\u0AA5"))

# TestFilterIDs
add(T, 'TestFilterIDs', 1210, 'id', "[aeiou]Any-Hex", F, "quizzical", c("q\\\\u0075\\\\u0069zz\\\\u0069c\\\\u0061l"), note="expected is literal backslash-u text; uses ID filter")
add(T, 'TestFilterIDs', 1210, 'id', "[aeiou]Any-Hex;[^5]Hex-Any", F, "quizzical", c("q\\\\u0075izzical"), note="expected is literal backslash-u text; uses ID filters")
add(T, 'TestFilterIDs', 1210, 'id', "[abc]Null", F, "xyz", "xyz", note="uses ID filter")

# TestCaseMap
add(T, 'TestCaseMap', 1252, 'id', "Any-Upper[^xyzXYZ]", F, "The quick brown fox jumped over the lazy dogs.", "THE QUICK BROWN FOx JUMPED OVER THE LAzy DOGS.", note="uses ID filter")
add(T, 'TestCaseMap', 1254, 'id', "Any-Lower[^xyzXYZ]", F, "The quIck brown fOX jUMPED OVER THE LAzY dogs.", "the quick brown foX jumped over the lazY dogs.", note="uses ID filter")
add(T, 'TestCaseMap', 1256, 'id', "Any-Title[^xyzXYZ]", F, "the quick brown foX can't jump over the laZy dogs.", "The Quick Brown FoX Can't Jump Over The LaZy Dogs.", note="uses ID filter")

# TestNameMap
add(T, 'TestNameMap', 1282, 'id', "Any-Name[^abc]", F,
    u("\\u00A0abc\\u4E01\\u00B5\\u0A81\\uFFFD\\u0004\\u0009\\u0081\\uFFFF"),
    u("\\\\N{NO-BREAK SPACE}abc\\\\N{CJK UNIFIED IDEOGRAPH-4E01}\\\\N{MICRO SIGN}\\\\N{GUJARATI SIGN CANDRABINDU}\\\\N{REPLACEMENT CHARACTER}\\\\N{<control-0004>}\\\\N{<control-0009>}\\\\N{<control-0081>}\\\\N{<noncharacter-FFFF>}"),
    note="uses ID filter")
add(T, 'TestNameMap', 1284, 'id', "Name-Any", F,
    "{\\N { NO-BREAK SPACE}abc\\N{  CJK UNIFIED  IDEOGRAPH-4E01  }\\N{x\\N{MICRO SIGN}\\N{GUJARATI SIGN CANDRABINDU}\\N{REPLACEMENT CHARACTER}\\N{<control-0004>}\\N{<control-0009>}\\N{<control-0081>}\\N{<noncharacter-FFFF>}\\N{<control-0004>}\\N{",
    u("{\\u00A0abc\\u4E01\\\\N{x\\u00B5\\u0A81\\uFFFD\\u0004\\u0009\\u0081\\uFFFF\\u0004\\\\N{"),
    note="input via UNICODE_STRING_SIMPLE (not unescaped): literal \\N{...} text")
NM = u("{\\u00A0abc\\u4E01\\\\N{x\\u00B5\\u0A81\\uFFFD\\u0004\\u0009\\u0081\\uFFFF\\u0004\\\\N{")
add(T, 'TestNameMap', 1301, 'id', "Any-Name;Name-Any", F, NM, NM)

# TestNormalizationTransliterator
canon, _ = parse_array(T, 1400, 'const char* CANON[] = {')
compat, _ = parse_array(T, 1400, 'const char* COMPAT[] = {')
canon = [x for x in canon if x is not None]; compat = [x for x in compat if x is not None]
for i in range(0, len(canon), 3):
    a, d, cc = (icu_unescape(x) for x in canon[i:i+3])
    add(T, 'TestNormalizationTransliterator', 1475, 'id', "NFD", F, a, d)
    add(T, 'TestNormalizationTransliterator', 1476, 'id', "NFC", F, a, cc)
for i in range(0, len(compat), 3):
    a, d, cc = (icu_unescape(x) for x in compat[i:i+3])
    add(T, 'TestNormalizationTransliterator', 1493, 'id', "NFKD", F, a, d)
    add(T, 'TestNormalizationTransliterator', 1494, 'id', "NFKC", F, a, cc)
add(T, 'TestNormalizationTransliterator', 1507, 'id', "NFD; [x]Remove", F, u("\\u010dx"), u("c\\u030C"))

# TestBasicTransliteratorEvenWithoutData (C++ u"" literals -> real chars)
TD = "\u0124e\u0301 \uFB01nd x"
BT = [("NFD", "H\u0302e\u0301 \uFB01nd x"), ("NFC", "\u0124\u00E9 \uFB01nd x"), ("NFKD", "H\u0302e\u0301 find x"), ("NFKC", "\u0124\u00E9 find x"),
      ("Hex-Any", "\u0124e\u0301 \uFB01nd x"), ("Lower", "\u0125e\u0301 \uFB01nd x"), ("[:^L:]Remove", "\u0124e\uFB01ndx"), ("NFD; [x]Remove", "H\u0302e\u0301 \uFB01nd "),
      ("Lower; NFKD;", "h\u0302e\u0301 find x"), ("Lower; NFKD; [:^L:]Remove; NFC;", "hefindx"), ("[:Nonspacing Mark:] Remove;", "\u0124e \uFB01nd x"),
      ("NFD; [:Nonspacing Mark:] Remove; NFC;", "He \uFB01nd x")]
for i_d, ex in BT:
    add(T, 'TestBasicTransliteratorEvenWithoutData', 1570, 'id', i_d, F, TD, ex, note="check is `if (data != expected)` (plain transliterate, no expect())")

# TestCompoundRBT
add(T, 'TestCompoundRBT', 1609, 'rules', "::Hex-Any;\n" "::Any-Lower;\n" "a > '.A.';\n" "b > '.B.';\n" "::[^t]Any-Upper;", F,
    c("\\\\u0043at in the hat, bat on the mat"), "C.A.t IN tHE H.A.t, .B..A.t ON tHE M.A.t", note="input via UNICODE_STRING_SIMPLE: literal \\u0043 text (decoded by ::Hex-Any)")
skip(T, 'TestCompoundRBT', 1612, 'toRules() checks (and Upper(Lower);(NFKC) inverse-ID checks)')
skip(T, 'TestCompoundFilter', 1723, 'filter set via adoptFilter(new UnicodeSet("[^A]")) on compound "Greek-Latin; Latin-Greek; Lower"; input BA\\u039A\\u0391 -> \\u03b2A\\u03ba\\u03b1')

# TestRemove
add(T, 'TestRemove', 1738, 'id', "Remove[abc]", F, "Able bodied baker's cats", "Ale odied ker's ts", note="uses ID filter")
add(T, 'TestRemove', 1743, 'id', "Remove[abc]", F, "Able bodied baker's cats", "Ale odied ker's ts", note="clone(); uses ID filter")
skip(T, 'TestToRules', 1831, 'toRules() / UnicodeSet toPattern checks only')

# TestContext
skip(T, 'TestContext', 1874, 'UTransPosition {0,2,0,1}: rules "de > x; {d}e > y;" input "de" -> "ye"')
add(T, 'TestContext', 1879, 'rules', "ab{c} > z;", F, "xadabdabcy", "xadabdabzy")

# TestSupplemental
add(T, 'TestSupplemental', 1886, 'rules', u("$a=\\U00010300; $s=[\\U00010300-\\U00010323];" "a > $a; $s > i;"), F, u("ab\\U0001030Fx"), u("\\U00010300bix"),
    note="rules via CharsToUnicodeString: escapes already unescaped to real supplementary chars")
add(T, 'TestSupplemental', 1891, 'rules', u("$a=[a-z\\U00010300-\\U00010323];" "$b=[A-Z\\U00010400-\\U0001044D];" "($a)($b) > $2 $1;"), F,
    u("aB\\U00010300\\U00010400c\\U00010401\\U00010301D"), u("Ba\\U00010400\\U00010300\\U00010401cD\\U00010301"), note="rules via CharsToUnicodeString (unescaped)")
add(T, 'TestSupplemental', 1905, 'rules', u("$a=[a\\U00010300-\\U00010323];" "$a {x} > | @ \\U00010400;" "{$a} [^\\u0000-\\uFFFF] > y;"), F,
    u("kax\\U00010300xm"), u("ky\\U00010400y\\U00010400m"), note="rules via CharsToUnicodeString (unescaped)")
SUPP = u("\\U00010330\\U0010FF00\\U000E0061\\u00A0")
add(T, 'TestSupplemental', 1911, 'id', "Any-Name", F, u("\\U00010330\\U000E0061\\u00A0"), c("\\\\N{GOTHIC LETTER AHSA}\\\\N{TAG LATIN SMALL LETTER A}\\\\N{NO-BREAK SPACE}"))
add(T, 'TestSupplemental', 1915, 'id', "Any-Hex/Unicode", F, SUPP, "U+10330U+10FF00U+E0061U+00A0")
add(T, 'TestSupplemental', 1919, 'id', "Any-Hex/C", F, SUPP, c("\\\\U00010330\\\\U0010FF00\\\\U000E0061\\\\u00A0"))
add(T, 'TestSupplemental', 1923, 'id', "Any-Hex/Perl", F, SUPP, c("\\\\x{10330}\\\\x{10FF00}\\\\x{E0061}\\\\x{A0}"))
add(T, 'TestSupplemental', 1927, 'id', "Any-Hex/Java", F, SUPP, c("\\\\uD800\\\\uDF30\\\\uDBFF\\\\uDF00\\\\uDB40\\\\uDC61\\\\u00A0"))
add(T, 'TestSupplemental', 1931, 'id', "Any-Hex/XML", F, SUPP, "&#x10330;&#x10FF00;&#xE0061;&#xA0;")
add(T, 'TestSupplemental', 1935, 'id', "Any-Hex/XML10", F, SUPP, "&#66352;&#1113856;&#917601;&#160;")
add(T, 'TestSupplemental', 1939, 'id', c("[\\\\U000E0000-\\\\U000E0FFF] Remove"), F, SUPP, u("\\U00010330\\U0010FF00\\u00A0"), note="ID via UNICODE_STRING_SIMPLE: filter keeps literal \\U escape (parsed by UnicodeSet)")

# TestQuantifier
Q = 'TestQuantifier'
add(T, Q, 1947, 'rules', "a+ {b} > | @@ c; A > a; (a+ c) > '(' $1 ')';", F, "AAAAAb", "aaa(aac)")
add(T, Q, 1952, 'rules', "{b} a+ > c @@ |; (a+) > '(' $1 ')';", F, "baaaaa", "caa(aaa)")
add(T, Q, 1957, 'rules', "{(b)} a+ > $1 @@ |; (a+) > '(' $1 ')';", F, "baaaaa", "baa(aaa)")
skip(T, Q, 1963, 'UTransPosition {0,5,3,5}: "a+ {b} > | @@ c; x > y; (a+ c) > \'(\' $1 \')\';" "xxxab" -> "xxx(ac)"')
skip(T, Q, 1970, 'UTransPosition {0,4,0,2}: "{b} a+ > c @@ |; x > y; a > A;" "baxx" -> "caxx"')
add(T, Q, 1976, 'rules', "{b} a+ > c @@ |; x > y; a > A;", F, "baxx", "cayy")
add(T, Q, 1980, 'rules', "(ab)? c > d;", F, "c abc ababc", "d d abd")
add(T, Q, 1986, 'rules', "(ab)+ {x} > '(' $1 ')';", F, "x abx ababxy", "x ab(ab) abab(ab)y")
add(T, Q, 1990, 'rules', "b+ > x;", F, "ac abc abbc abbbc", "ac axc axc axc")
add(T, Q, 1994, 'rules', "[abc]+ > x;", F, "qac abrc abbcs abtbbc", "qx xrx xs xtx")
add(T, Q, 1998, 'rules', "q{(ab)+} > x;", F, "qa qab qaba qababc qaba", "qa qx qxa qxc qxa")
add(T, Q, 2002, 'rules', "q(ab)* > x;", F, "qa qab qaba qababc", "xa x xa xc")
add(T, Q, 2008, 'rules', "q(ab)* > '(' $1 ')';", F, "qa qab qaba qababc", "()a (ab) (ab)a (ab)c")
add(T, Q, 2014, 'rules', "'ab'+ > x;", F, "bb ab ababb", "bb x xb")
add(T, Q, 2020, 'rules', "$var = ab; $var+ > x;", F, "bb ab ababb", "bb x xb")

skip(T, 'TestSTV', 2107, 'registerInstance() of custom C++ Transliterator subclass (TestTrans); no transliteration output checked')
add(T, 'TestNFDChainRBT', 2198, 'rules', "::NFD; aa > Q; a > q;", F, "aa", "Q")
add(T, 'TestEmptyContext', 2392, 'rules', " { a } > b;", F, "xay a ", "xby b ")

# TestCompoundFilterID
add(T, 'TestCompoundFilterID', 2448, 'id', "[b]; Latin-Greek; Upper; ([xyz])", F, "abc", u("a\\u0392c"), note="global filter + inverse filter in ID")
add(T, 'TestCompoundFilterID', 2448, 'id', u("[b]; (Lower); Latin-Greek; Upper(); ([\\u0392])"), R, u("\\u0391\\u0392\\u0393"), u("\\u0391b\\u0393"), note="ID via CharsToUnicodeString (\\u0392 unescaped to real char)")
add(T, 'TestCompoundFilterID', 2448, 'rules', "#\n::[b]; ::Latin-Greek; ::Upper; ::([xyz]);", F, "abc", u("a\\u0392c"))
add(T, 'TestCompoundFilterID', 2448, 'rules', u("#\n::[b]; ::(Lower); ::Latin-Greek; ::Upper(); ::([\\u0392]);".replace('\n', '\\n')), R, u("\\u0391\\u0392\\u0393"), u("\\u0391b\\u0393"), note="rules via CharsToUnicodeString (\\u0392 unescaped to real char)")

# TestPropertySet
add(T, 'TestPropertySet', 2461, 'rules', c("a>A; \\\\p{Lu}>x; \\\\p{ANY}>y;"), F, "abcDEF", "Ayyxxx")
add(T, 'TestPropertySet', 2462, 'rules', "(.+)>'[' $1 ']';", F, " a stitch \n in time \r saves 9", "[ a stitch ]\n[ in time ]\r[ saves 9]")

# TestNewEngine
add(T, 'TestNewEngine', 2478, 'id', "Latin-Hiragana", F, u("a\\u3042\\u30A2"), u("\\u3042\\u3042\\u30A2"))
skip(T, 'TestNewEngine', 2519, 'CompoundTransliterator built from array {a_to_A rules, NFD, A_to_b rules} with adopted UnicodeSet filter [:Ll:]; "aAaA" -> "bAbA"')
add(T, 'TestNewEngine', 2533, 'rules', "$smooth = x; $macron = q; [:^L:] { ([aeiouyAEIOUY] $macron?) } [^aeiouyAEIOUY$smooth$macron] > | $1 $smooth ;", F, "a", "ax")
GR = u("$ddot = \\u0308 ;" "$lcgvowel = [\\u03b1\\u03b5\\u03b7\\u03b9\\u03bf\\u03c5\\u03c9] ;" "$rough = \\u0314 ;" "($lcgvowel+ $ddot?) $rough > h | $1 ;" "\\u03b1 <> a ;" "$rough <> h ;")
add(T, 'TestNewEngine', 2545, 'rules', GR, F, u("\\u03B1\\u0314"), "ha", note="rules via CharsToUnicodeString (unescaped)")

# TestQuantifiedSegment
add(T, 'TestQuantifiedSegment', 2554, 'rules', "([abc]+) > x $1 x;", F, "cba", "xcbax")
add(T, 'TestQuantifiedSegment', 2557, 'rules', "([abc])+ > x $1 x;", F, "cba", "xax")
add(T, 'TestQuantifiedSegment', 2560, 'rules', "([abc])+ { q > x $1 x;", F, "cbaq", "cbaxax")
add(T, 'TestQuantifiedSegment', 2563, 'rules', "{q} ([a-d])+ > '(' $1 ')';", F, "ddqcba", "dd(a)cba")

# Ram's tests
def rt(test, fstart, lf, lr, idf, idr):
    src, _ = parse_array(T, fstart, 'const char* const source[')
    exp, _ = parse_array(T, fstart, 'const char* const expected[')
    assert len(src) == len(exp), (test, len(src), len(exp))
    for s_, e_ in zip(src, exp):
        add(T, test, lf, 'id', idf, F, icu_unescape(s_), icu_unescape(e_))
        add(T, test, lr, 'id', idr, F, icu_unescape(e_), icu_unescape(s_))
    return src, exp
rt('TestDevanagariLatinRT', 2606, 2740, 2741, "Latin-Devanagari", "Devanagari-Latin")
rt('TestTeluguLatinRT', 2747, 2788, 2789, "Latin-Telugu", "Telugu-Latin")
rt('TestSanskritLatinRT', 2795, 2848, 2849, "Latin-Devanagari", "Devanagari-Latin")
src, _ = parse_array(T, 2856, 'const char* const source[] = {')
exp, _ = parse_array(T, 2856, 'const char* const expected[MAX_LEN] = {')
assert len(src) == len(exp)
for s_, e_ in zip(src, exp):
    s_, e_ = icu_unescape(s_), icu_unescape(e_)
    add(T, 'TestCompoundLatinRT', 2917, 'id', "Devanagari-Latin;Latin-Devanagari", F, e_, e_)
    add(T, 'TestCompoundLatinRT', 2918, 'id', "Latin-Devanagari;Devanagari-Latin", F, s_, s_)
    add(T, 'TestCompoundLatinRT', 2919, 'id', "Latin-Telugu;Telugu-Latin", F, s_, s_)

# TestGurmukhiDevanagari: enumerate the two UnicodeSets
def rng(a, b): return list(range(a, b + 1))
vowel = sorted(set(rng(0x905, 0x90A) + [0x90F, 0x910, 0x913, 0x914] + rng(0x93E, 0x942) + [0x947, 0x948, 0x94B, 0x94C, 0x94D]))
nonv = sorted(set(rng(0x915, 0x928) + rng(0x92A, 0x930)))
for cp in vowel:
    add(T, 'TestGurmukhiDevanagari', 2956, 'id', "Devanagari-Gurmukhi", F, chr(cp) + "\u0902", chr(cp + 0x100) + "\u0A02",
        note="generated by iterating UnicodeSet [\\u0905-\\u090A \\u090F\\u0910\\u0913\\u0914 \\u093e-\\u0942\\u0947\\u0948\\u094B\\u094C\\u094D]")
for cp in nonv:
    add(T, 'TestGurmukhiDevanagari', 2964, 'id', "Devanagari-Gurmukhi", F, chr(cp) + "\u0902", chr(cp + 0x100) + "\u0A70",
        note="generated by iterating UnicodeSet [\\u0915-\\u0928\\u092A-\\u0930]")

add(T, 'TestLocaleInstantiation', 2980, 'id', "ru_RU-Latin", F, "\u0430", "a", note="locale-based ID")
add(T, 'TestLocaleInstantiation', 2989, 'id', "en-el", F, "a", "\u03B1", note="locale-based ID")
add(T, 'TestTitleAccents', 3005, 'id', "Title", F, u("a\\u0300b can't abe"), u("A\\u0300b Can't Abe"))
for i_d, a, b in [("Latin-el", "b", "\\u03bc\\u03c0"), ("Latin-Greek", "b", "\\u03B2"), ("Greek-Latin/UNGEGN", "\\u03B2", "v"), ("el-Latin", "\\u03B2", "v"), ("Greek-Latin", "\\u03B2", "b")]:
    add(T, 'TestLocaleResource', 3032, 'id', i_d, F, u(a), u(b))

# TestToRulesMark
TRM = ("::[[:Latin:][:Mark:]];" "::NFKD (NFC);" "::Lower (Lower);" "a <> \\u03B1;" "::NFKC (NFD);" "::Upper (Lower);" "::Lower ();" "::([[:Greek:][:Mark:]]);")
TRM = c(TRM.replace('\\u', '\\\\u'))
add(T, 'TestToRulesMark', 3273, 'rules', TRM, F, "\u00E1", "\u03AC", note="rule text keeps \\u03B1 escape for the rule parser (US_INV, not unescaped)")
add(T, 'TestToRulesMark', 3274, 'rules', TRM, R, "\u03AC", "\u00E1", note="createFromRules(..., UTRANS_REVERSE)")
skip(T, 'TestToRulesMark', 3276, 'checkRules(): toRules() comparison')

# TestEscape
add(T, 'TestEscape', 3293, 'id', "Hex-Any", F, c("\\\\x{40}\\\\U00000031&#x32;&#81;"), "@12Q", note="input is literal escape text")
add(T, 'TestEscape', 3304, 'id', "Any-Hex/C", F, u("A\\U0010BEEF\\uFEED"), c("\\\\u0041\\\\U0010BEEF\\\\uFEED"))
add(T, 'TestEscape', 3315, 'id', "Any-Hex/Java", F, u("A\\U0010BEEF\\uFEED"), c("\\\\u0041\\\\uDBEF\\\\uDEEF\\\\uFEED"))
add(T, 'TestEscape', 3326, 'id', "Any-Hex/Perl", F, u("A\\U0010BEEF\\uFEED"), c("\\\\x{41}\\\\x{10BEEF}\\\\x{FEED}"))

# TestSpecialCases
dee, DEE = chr(0x1043C), chr(0x10414)
NORM_SRC = u("a\\u0300 \\u00E0 \\u1100\\u1161 \\uFF76\\uFF9E\\u03D3")
for f in ["NFD", "NFC", "NFKD", "NFKC"]:
    add(T, 'TestSpecialCases', 3524, 'id', f, F, NORM_SRC, unicodedata.normalize(f, NORM_SRC),
        note="expected not stated in test: computed by test via Normalizer::normalize; here via Python unicodedata %s" % unicodedata.unidata_version)
add(T, 'TestSpecialCases', 3524, 'id', "Greek-Latin/UNGEGN", F, u("(\\u03BC\\u03C0)"), "(b)")
skip(T, 'TestSpecialCases', 3524, 'Greek-Latin/FAKE: custom rules registered via registerInstance (overrides an ID); "(\\u03BC\\u03C0)" -> "(b)"')
skip(T, 'TestSpecialCases', 3524, '"nfd;Dev1;Dev2;nfc" uses custom registered Any-Dev1/Any-Dev2 rule transliterators; "xy" -> "Z"')
CS = u("ab'cD \\uFB00i\\u0131I\\u0130 \\u01C7\\u01C8\\u01C9 ") + dee + DEE
add(T, 'TestSpecialCases', 3524, 'id', "Title", F, u("ab'cD ffi\\u0131I\\u0130 \\u01C7\\u01C8\\u01C9 ") + dee + DEE, u("Ab'cd Ffi\\u0131ii\\u0307 \\u01C8\\u01C9\\u01C9 ") + DEE + dee)
add(T, 'TestSpecialCases', 3524, 'id', "Upper", F, CS, u("AB'CD FFIII\\u0130 \\u01C7\\u01C7\\u01C7 ") + DEE + DEE)
add(T, 'TestSpecialCases', 3524, 'id', "Lower", F, CS, u("ab'cd \\uFB00i\\u0131ii\\u0307 \\u01C9\\u01C9\\u01C9 ") + dee + dee)
add(T, 'TestSpecialCases', 3524, 'id', "Upper", F, CS, CS.upper(), note="expected not stated in test: computed via UnicodeString::toUpper(Locale::getUS()); here via Python str.upper()")
add(T, 'TestSpecialCases', 3524, 'id', "Lower", F, CS, CS.lower(), note="expected not stated in test: computed via UnicodeString::toLower(Locale::getUS()); here via Python str.lower()")
add(T, 'TestSpecialCases', 3524, 'id', "Greek-Latin/UNGEGN", F, u("\\u03C3 \\u03C3\\u03C2 \\u03C2\\u03C3"), u("s ss s\\u0331s\\u0331"))
add(T, 'TestSpecialCases', 3524, 'id', "Latin-Greek/UNGEGN", F, u("s ss s\\u0331s\\u0331"), u("\\u03C3 \\u03C3\\u03C2 \\u03C2\\u03C3"))
add(T, 'TestSpecialCases', 3524, 'id', "Greek-Latin", F, u("\\u03C3 \\u03C3\\u03C2 \\u03C2\\u03C3"), u("s ss s\\u0331s\\u0331"))
add(T, 'TestSpecialCases', 3524, 'id', "Latin-Greek", F, u("s ss s\\u0331s\\u0331"), u("\\u03C3 \\u03C3\\u03C2 \\u03C2\\u03C3"))
add(T, 'TestSpecialCases', 3524, 'id', "Upper", F, u("tat\\u02B9\\u00E2na"), u("TAT\\u02B9\\u00C2NA"))
add(T, 'TestSpecialCases', 3524, 'id', "Lower", F, u("TAT\\u02B9\\u00C2NA"), u("tat\\u02B9\\u00E2na"))
add(T, 'TestSpecialCases', 3524, 'id', "Title", F, u("tat\\u02B9\\u00E2na"), u("Tat\\u02B9\\u00E2na"))

skip(T, 'TestIncrementalProgress', 3733, 'incremental transliterate(text, UTransPosition) progress check over all available IDs; no fixed expected output')

# TestFunction
add(T, 'TestFunction', 3771, 'rules', "([:Lu:]) > $1 '(' &Lower( $1 ) '=' &Hex( &Any-Lower( $1 ) ) ')';", F, "The Quick Brown Fox",
    c("T(t=\\\\u0074)he Q(q=\\\\u0071)uick B(b=\\\\u0062)rown F(f=\\\\u0066)ox"), note="expected contains literal backslash-u text")

# TestMulticharStringSet
add(T, 'TestMulticharStringSet', 3820, 'rules', "       [{aa}]       > x;" "         a          > y;" "       [b{bc}]      > z;" "[{gd}] { e          > q;" "         e } [{fg}] > r;",
    F, "a aa ab bc d gd de gde gdefg ddefg", "y x yz z d gd de gdq gdqfg ddrfg")
add(T, 'TestMulticharStringSet', 3839, 'rules', "    [a {ab} {abc}]    > x;" "           b          > y;" "           c          > z;" " q [t {st} {rst}] { e > p;",
    F, "a ab abc qte qste qrste", "x x x qtp qstp qrstp")

# TestUserFunction
add(T, 'TestUserFunction', 3905, 'rules', c("[\\\\{\\\\}] > ; '\\\\N' > ;"), F, c("\\\\N{name}"), "name", note="rules and input via UNICODE_STRING_SIMPLE (literal backslashes)")
skip(T, 'TestUserFunction', 3923, 'custom-registered ID Any-hex2 (registerFactory) from rules "(.) > &hex($1);"; "abc" -> \\u0061\\u0062\\u0063')
skip(T, 'TestUserFunction', 3941, 'custom-registered ID Any-gif2 using registered &Gif/&Hex2 functions')
skip(T, 'TestUserFunction', 3953, 'rules call &RemoveCurly(), a custom-registered ID (registerFactory)')

add(T, 'TestAnyX', 3977, 'id', "Any-Latin", F, u("greek:\\u03B1\\u03B2\\u03BA\\u0391\\u0392\\u039A hiragana:\\u3042\\u3076\\u304F cyrillic:\\u0430\\u0431\\u0446"), "greek:abkABK hiragana:abuku cyrillic:abc")
skip(T, 'TestSourceTargetSet', 4069, 'getSourceSet()/getTargetSet() UnicodeSet checks only')
add(T, 'TestPatternWhiteSpace', 4098, 'rules', u("a > \\u200E b;"), F, "a", "b", note="rule text contains a real U+200E (CharsToUnicodeString)")

# TestAlternateSyntax
add(T, 'TestAlternateSyntax', 4221, 'rules', u("a \\u2192 x; b \\u2190 y; c \\u2194 z"), F, "abc", "xbz", note="rules via CharsToUnicodeString (real arrow chars)")
add(T, 'TestAlternateSyntax', 4224, 'rules', u("([:^ASCII:]) \\u2192 \\u2206Name($1);"), F, u("<=\\u2190; >=\\u2192; <>=\\u2194; &=\\u2206"),
    c("<=\\\\N{LEFTWARDS ARROW}; >=\\\\N{RIGHTWARDS ARROW}; <>=\\\\N{LEFT RIGHT ARROW}; &=\\\\N{INCREMENT}"), note="rules via CharsToUnicodeString (real arrow chars)")

# TestBeginEnd
L = lines(T)
be_start = next(i for i, l in enumerate(L) if 'BEGIN_END_RULES_13 = {' in l)
be13 = tokenize('\n'.join(L[be_start + 1: next(j for j in range(be_start, len(L)) if L[j].strip() == '};')]))
assert len(be13) == 1
BE13 = be13[0]
tc_start = next(i for i, l in enumerate(L) if 'BEGIN_END_TEST_CASES[][3] = {' in l)
tc_end = next(j for j in range(tc_start, len(L)) if L[j].strip() == '};')
body = '\n'.join(L[tc_start + 1: tc_end]).replace('BEGIN_END_RULES_13', '"' + BE13.replace('\\', '\\\\').replace('"', '\\"') + '"')
toks = tokenize(body)
toks = [t_ for t_ in toks if t_ is not None]
assert len(toks) % 3 == 0, len(toks)
cases = [toks[i:i+3] for i in range(0, len(toks), 3)]
for r_, a, b in cases:
    add(T, 'TestBeginEnd', 4395, 'rules', r_, F, a, b, note="BEGIN_END_TEST_CASES; rule text is US_INV (backslash escapes kept for the rule parser)")
add(T, 'TestBeginEnd', 4409, 'rules', cases[-1][0], R, "xy XY XYZ yz YZ", "xy abc xaba yz aba", note="createFromRules(..., UTRANS_REVERSE)")
skip(T, 'TestBeginEndToRules', 4453, 'toRules() round trip of BEGIN_END_TEST_CASES (same vectors as TestBeginEnd)')
skip(T, 'TestBeginEndToRules', 4479, 'toRules() round trip of reversed rules (same vector as TestBeginEnd line 4409)')

# TestHalfwidthFullwidth
hh, ff = u("\\uFFE9\\uFFEA\\uFFEB\\uFFEC\\u0061\\uFF71\\u00AF\\u0020"), u("\\u2190\\u2191\\u2192\\u2193\\uFF41\\u30A2\\uFFE3\\u3000")
add(T, 'TestHalfwidthFullwidth', 4625, 'id', "Halfwidth-Fullwidth", F, hh, ff)
add(T, 'TestHalfwidthFullwidth', 4626, 'id', "Fullwidth-Halfwidth", F, ff, hh)

# TestThai
thai_start = next(i for i, l in enumerate(L) if 'const char *thaiText =' in l)
thai = tokenize('\n'.join(L[thai_start + 1: next(j for j in range(thai_start, len(L)) if L[j].rstrip().endswith('";'))]) + '\n' + L[next(j for j in range(thai_start, len(L)) if L[j].rstrip().endswith('";'))].rstrip()[:-1])
lat_start = next(i for i, l in enumerate(L) if 'const char *latinText =' in l)
lat_end = next(j for j in range(lat_start, len(L)) if L[j].rstrip().endswith('";'))
latin = tokenize('\n'.join(L[lat_start + 1: lat_end]) + '\n' + L[lat_end].rstrip()[:-1])
assert len(thai) == 1 and len(latin) == 1
add(T, 'TestThai', 4717, 'id', "Any-Latin", F, icu_unescape(thai[0]), icu_unescape(latin[0]),
    note="test first applies Any-Latin to the Thai text, then expect(Any-Latin, result, latin) (idempotence); this entry is Thai -> expected Latin. Depends on Thai dictionary break iteration")

skip(T, 'TestCompoundInverse/TestAliasInverseID/TestCompoundInverseID/TestIDForms/TestCreateInstance/TestLiberalizedID/TestDisplayName/TestRegisterAlias', 0, 'ID / inverse-ID / display-name checks only, no transliteration output')

# ---------------- cpdtrtst.cpp ----------------
P = 'cpdtrtst.cpp'
for i_d, a, b in [("Any-Hex;Hex-Any;Any-Hex", "hello", c("\\\\u0068\\\\u0065\\\\u006C\\\\u006C\\\\u006F")),
                  ("Any-Hex;Hex-Any", "hello! How are you?", "hello! How are you?"),
                  ("Latin-Cyrillic;Cyrillic-Latin", "a'b'k'd'e'f'g'h'i'j'Shch'shch'zh'h", "a'b'k'd'e'f'g'h'i'j'Shch'shch'zh'h"),
                  ("Latin-Greek;Greek-Latin", "ABGabgAKLMN", "ABGabgAKLMN"),
                  ("Hiragana-Katakana", u("\\u3041\\u308f\\u3099\\u306e\\u304b\\u3092\\u3099"), u("\\u30A1\\u30f7\\u30ce\\u30ab\\u30fa")),
                  ("Hiragana-Katakana;Katakana-Hiragana", u("\\u3041\\u308f\\u3099\\u306e\\u304b\\u3051"), u("\\u3041\\u308f\\u3099\\u306e\\u304b\\u3051")),
                  ("Katakana-Hiragana;Hiragana-Katakana", u("\\u30A1\\u30f7\\u30ce\\u30f5\\u30f6"), u("\\u30A1\\u30f7\\u30ce\\u30ab\\u30b1")),
                  ("Latin-Katakana;Katakana-Latin", "vavivuvevohuzizuzonyinyunyasesuzezu", "vavivuvevohuzizuzonyinyunyasesuzezu")]:
    add(P, 'TestTransliterate', 397, 'id', i_d, F, a, b, note="new CompoundTransliterator(id) == createInstance(id)")

# ---------------- transapi.cpp ----------------
A = 'transapi.cpp'
for i_d, a, b in [("Any-Hex", "hello", c("\\\\u0068\\\\u0065\\\\u006C\\\\u006C\\\\u006F")),
                  ("Hex-Any", c("\\\\u0068\\\\u0065\\\\u006C\\\\u006C\\\\u006F"), "hello"),
                  ("Latin-Devanagari", u("bha\\u0304rata"), u("\\u092D\\u093E\\u0930\\u0924")),
                  ("Latin-Devanagari", "kra ksha khra gra cra dya dhya", u("\\u0915\\u094D\\u0930 \\u0915\\u094D\\u0936 \\u0916\\u094D\\u0930 \\u0917\\u094D\\u0930 \\u091a\\u094D\\u0930 \\u0926\\u094D\\u092F \\u0927\\u094D\\u092F")),
                  ("Devanagari-Latin", u("\\u092D\\u093E\\u0930\\u0924"), u("bh\\u0101rata"))]:
    add(A, 'TestTransliterate1', 306, 'id', i_d, F, a, b)
D2 = [("Any-Hex", "hello! How are you?", 0, 5, c("\\\\u0068\\\\u0065\\\\u006C\\\\u006C\\\\u006F"), c("\\\\u0068\\\\u0065\\\\u006C\\\\u006C\\\\u006F! How are you?")),
      ("Any-Hex", "hello! How are you?", 7, 12, c("\\\\u0048\\\\u006F\\\\u0077\\\\u0020\\\\u0061"), c("hello! \\\\u0048\\\\u006F\\\\u0077\\\\u0020\\\\u0061re you?")),
      ("Hex-Any", u("\\u0068\\u0065\\u006C\\u006C\\u006F\\u0021\\u0020"), 0, 5, "hello", "hello! "),
      ("Devanagari-Latin", u("\\u092D\\u093E\\u0930\\u0924"), 0, 1, "bha", u("bha\\u093E\\u0930\\u0924")),
      ("Devanagari-Latin", u("\\u092D\\u093E\\u0930\\u0924"), 1, 2, u("\\u0314\\u0101"), u("\\u092D\\u0314\\u0101\\u0930\\u0924"))]
for i_d, s_, st, li, sub_exp, full_exp in D2:
    add(A, 'TestTransliterate2', 353, 'id', i_d, F, s_[st:li], sub_exp, note="input is the substring [%d,%d) extracted by the test from %r, then fully transliterated" % (st, li, s_))
    add(A, 'TestTransliterate2', 357, 'id', i_d, F, s_, full_exp, note="start/limit offsets: transliterate(text, start=%d, limit=%d)" % (st, li), start=st, limit=li)
rs = "This is the replaceable String"
for st, li, ex in [(0, 0, "This is the replaceable String"), (2, 3, c("Th\\\\u0069s is the replaceable String")),
                   (21, 23, c("Th\\\\u0069s is the repl\\\\u0061\\\\u0063eable String")), (14, 17, c("Th\\\\u0069s is t\\\\u0068\\\\u0065\\\\u0020repl\\\\u0061\\\\u0063eable String"))]:
    add(A, 'TestTransliterate3', 410, 'id', "Any-Hex", F, rs, ex, note="start/limit offsets; cumulative: input is the previous step's output", start=st, limit=li)
    rs = ex
skip(A, 'TestSimpleKeyboardTransliterator', 442, 'incremental transliterate(text, UTransPosition, insertion)')
skip(A, 'TestKeyboardTransliterator1', 505, 'incremental keyboard transliteration')
skip(A, 'TestKeyboardTransliterator1', 528, 'incremental keyboard transliteration (char insertion)')
skip(A, 'TestKeyboardTransliterator2', 878, 'incremental keyboard transliteration (keyboardAux)')
skip(A, 'TestKeyboardTransliterator3', 614, 'incremental transliterate(text, UTransPosition)')
NT = "Transliterate using null transliterator"
add(A, 'TestNullTransliterator', 634, 'id', "Any-Null", F, NT, NT, note="test calls transliterate(text, 0, length) i.e. full range")
skip(A, 'TestNullTransliterator', 646, 'finishTransliteration(text, UTransPosition)')
skip(A, 'TestGetAdoptFilter', 807, 'custom C++ UnicodeFilter (TestFilter1) via adoptFilter')
add(A, 'TestGetAdoptFilter', 820, 'id', "Any-Hex", F, "ABCabcbbCBa", c("\\\\u0041\\\\u0042\\\\u0043\\\\u0061\\\\u0062\\\\u0063\\\\u0062\\\\u0062\\\\u0043\\\\u0042\\\\u0061"), note="after adoptFilter(nullptr) i.e. no filter")
for ln in (831, 837):
    skip(A, 'TestGetAdoptFilter', ln, 'custom C++ UnicodeFilter (TestFilter2) via adoptFilter')
for ln in (845, 851):
    skip(A, 'TestGetAdoptFilter', ln, 'custom C++ UnicodeFilter (TestFilter3) via adoptFilter')

# ---------------- jamotest.cpp ----------------
J = 'jamotest.cpp'
JL = lines(J)
jn_start = next(i for i, l in enumerate(JL) if 'JamoTest::JAMO_NAMES_RULES =' in l)
jn_end = next(j for j in range(jn_start, len(JL)) if JL[j].rstrip().endswith('";'))
jrules = tokenize('\n'.join(JL[jn_start + 1: jn_end]) + '\n' + JL[jn_end].rstrip()[:-1])[0]
JMAP = {}
for m in re.finditer(r"'\(([A-Za-z]+)\)' <> \\u([0-9A-F]{4});", jrules):
    JMAP['(' + m.group(1) + ')'] = chr(int(m.group(2), 16))
assert len(JMAP) == 67, len(JMAP)
def n2j(s):
    out = ''
    i = 0
    while i < len(s):
        if s[i] == '(':
            j = s.index(')', i)
            out += JMAP[s[i:j+1]]; i = j + 1
        else:
            out += s[i]; i += 1
    return out
case, _ = parse_array(J, 66, 'static const char* CASE[] = {')
for i in range(0, len(case), 3):
    lat, nm, l2 = case[i:i+3]
    jm = n2j(nm)
    if l2 is None:
        add(J, 'TestJamo', 140, 'id', "Latin-Jamo", F, lat, jm, note="expected jamo from short names %s via JAMO_NAMES_RULES" % nm)
        add(J, 'TestJamo', 140, 'id', "Latin-Jamo", R, jm, lat, note="reverse = latinJamo->createInverse() (Jamo-Latin); 4-arg expect checks round trip")
    else:
        add(J, 'TestJamo', 143, 'id', "Latin-Jamo", F, lat, jm, note="expected jamo from short names %s" % nm)
        add(J, 'TestJamo', 144, 'id', "Latin-Jamo", R, jm, l2, note="reverse = latinJamo->createInverse() (Jamo-Latin)")
hg = "\uBC0F"; jm = n2j("(Mi)(I)(Cf)")
for ln, i_d, a, b in [(170, "NFD", hg, jm), (178, "NFC", jm, hg), (186, "Latin-Jamo", "mic", jm), (194, "Jamo-Latin", jm, "mich"),
                      (202, "Hangul-Latin", hg, "mich"), (210, "Latin-Hangul", "mic", hg), (218, "Hangul-Latin; Latin-Jamo", hg, jm),
                      (226, "Jamo-Latin; Latin-Hangul", jm, hg), (234, "Hangul-Latin; Latin-Hangul", hg, hg)]:
    add(J, 'TestPiecemeal', ln, 'id', i_d, F, a, b)
words, _ = parse_array(J, 230, 'static const char* const WHAT_IS_UNICODE[] = {')
for w in words:
    hw = icu_unescape(w)
    add(J, 'TestRealText', 410, 'id', "NFD;Jamo-Latin;Latin-Jamo;NFC", F, hw, hw,
        note="round trip; test builds CompoundTransliterator {NFC(NFD).inverse, Latin-Jamo.inverse, Latin-Jamo, NFC(NFD)}, expressed here as compound ID")

skip('trnserr.cpp', 'TestTransliteratorErrors/TestUnicodeSetErrors/TestRBTErrors/test23365Initialization/TestCoverage', 57, 'error-handling tests only (invalid ids/rules/positions); no transliteration output')

for d in E:
    assert d['line'] > 0
with open(OUT + 'icu-vectors.raw.json', 'w', encoding='utf-8') as fh:
    json.dump(E, fh, ensure_ascii=False, indent=1)
with open(OUT + 'icu-vectors-skipped.json', 'w', encoding='utf-8') as fh:
    json.dump(S, fh, ensure_ascii=False, indent=1)
print(len(E), 'entries', len(S), 'skipped')
