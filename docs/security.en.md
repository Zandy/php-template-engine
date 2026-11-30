# Security Guide

This document provides a secure usage guide for the Zandy_Template template engine.

## Table of Contents

- [Variable Access Security](#variable-access-security)
- [Code Execution Security](#code-execution-security)
- [Path Security](#path-security)
- [HTML Escaping and XSS Protection](#html-escaping-and-xss-protection)
- [Best Practices](#best-practices)

## Variable Access Security

### Problem Description

⚠️ **Important**: By default, templates can access all global variables, including system variables and configuration information.

### Security Risks

- **Variable leakage**: templates can access all global variables
- **Sensitive information leakage**: database connection details, API keys and the like may be exposed
- **Variable overriding**: variables may be overridden, affecting program logic

### Solutions

#### Solution 1: Whitelist mode (recommended for production)

```php
// Configure a whitelist so only the specified variables can be accessed by the template
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];

// Usage stays the same
$GLOBALS['user'] = $user;
$GLOBALS['data'] = $data;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

**Advantages**:
- Balances security and ease of use
- Only the specified variables can be accessed by the template
- Recommended for production

#### Solution 2: Explicit passing mode (most secure)

```php
// Pass variables explicitly for full control over variable access
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

**Advantages**:
- Most secure, with full control over variable access
- Does not rely on global variables
- Suited to scenarios with high security requirements

### Security Recommendations

1. **Development environment**: the fully open mode (default) may be used for convenient debugging
2. **Production environment**: whitelist mode or explicit passing mode is recommended
3. **High security requirements**: use explicit passing mode for full control over variable access
4. **Untrusted template sources**: explicit passing mode must be used, and PHP code blocks must be disabled

## Code Execution Security

### Problem Description

⚠️ **Important**: the following syntax allows arbitrary PHP code to be executed, so make sure the template source is trusted:

- `<!--{php}-->...<!--{/php}-->` - executes arbitrary PHP code
- `<!--{set ...}-->` - sets variables, and can execute code
- `<!--{include ...}-->` - includes PHP files

### Security Risks

- **Arbitrary code execution**: templates can execute arbitrary PHP code
- **System access**: can access the file system, the database and more
- **Data leakage**: sensitive files can be read

### Security Recommendations

1. **Trusted template source**:
   - If the templates are written by developers, these features may be used
   - Make sure template file permissions are correct

2. **Untrusted template source**:
   - PHP code blocks must be disabled (where possible)
   - Use a whitelist mechanism to restrict which files may be included
   - Strictly validate template paths

3. **Production environment**:
   - If the template source is untrusted, these features should be disabled
   - Consider filtering this syntax during the template parsing stage

### Sandbox Mode and Policy Object (v1.11.0)

**Compile-time sandbox** (`tpl_sandbox`): once enabled, the compile stage rejects `php` blocks, the `include`
family of directives, and superglobal access:

```php
$GLOBALS['siteConf']['tpl_sandbox'] = true;
```

**Sandbox policy object** (`tpl_sandbox_policy`): a fine-grained whitelist applied while the sandbox is on—
`Zandy_Template_SandboxPolicy` provides four levels of control: functions/methods/properties/static calls,
with string-aware call-surface extraction (string literal contents are not misread as calls):

```php
$policy = new Zandy_Template_SandboxPolicy();
$policy->allowFunction('strtoupper')->allowFunction('date');
$policy->allowMethod('getName');        // object method whitelist
$policy->allowProperty('name');         // object property whitelist
$policy->allowStatic('MyClass::fmt');   // static call whitelist
$GLOBALS['siteConf']['tpl_sandbox'] = true;
$GLOBALS['siteConf']['tpl_sandbox_policy'] = $policy;
```

Call surfaces not on the whitelist are rejected at **compile time** (with a diagnostic carrying the template line number)
and never make it into the artifact.

### eval Syntax Fallback Switch (v1.11.0)

Compiled artifacts are by default include-executed after validation via a temporary file + `php -l`; when the environment lacks
both exec and opcache, the engine falls back to executing the compiled artifact through eval. eval will **fully execute**
the artifact once (equivalent in side effects to include)—if a template contains side-effecting operations (such as a php block
that writes to the database), take care in dual-execution environments. It can be explicitly disabled:

```php
$GLOBALS['siteConf']['tpl_eval_fallback'] = false;
// Once disabled, a dual-lacking environment (no exec and no opcache) degrades to unvalidated + an error_log notice
```

## Path Security

### Protection Mechanism

The template engine automatically validates:

- ✅ The template directory must be inside `tplBaseDir`
- ✅ The cache directory must be inside `tplCacheBaseDir`
- ✅ Path traversal attacks are prevented (checked with `realpath()`)

### Path Validation Code

```php
// Template path validation
if (!$tplDir2 || !$tplBaseDir || false === stripos($tplDir2, $tplBaseDir)) {
    self::halt('$tplDir is not a valid tpl path', true);
}

// Cache path validation
if (!$cacheDir2 || !$tplCacheBaseDir || false === stripos(realpath($cacheDir2), $tplCacheBaseDir)) {
    self::halt('cache path is not valid', true);
}
```

### Security Recommendations

1. **Configure the correct paths**:
   - Make sure `tplBaseDir` and `tplCacheBaseDir` are configured correctly
   - Use absolute paths to avoid relative path problems

2. **File permissions**:
   - Template files: read-only permission
   - Cache directory: writable permission, but restrict access

3. **Path validation**:
   - The engine already validates paths automatically, so no extra handling is needed
   - Just make sure the configured paths are correct

## HTML Escaping and XSS Protection

### Escaping Strategy

Zandy_Template adopts a **manual escaping** strategy:

- **Default behavior**: no escaping (keeps backward compatibility)
- **Escaping method**: add the `|escape` modifier manually when escaping is needed
- **Syntax**:
  - Escaped: `{$var|escape}` → `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')`
  - Not escaped: `{$var}` → `$var`

### Usage Scenarios

#### Scenario 1: User input (must be escaped)

```html
<!-- User input must be escaped to prevent XSS attacks -->
Username: {$username|escape}
Comment: {$comment|escape}
Search keyword: {$keyword|escape}
```

**Why escaping is required**:
- User input may contain malicious scripts (such as `<script>alert('XSS')</script>`)
- Without escaping this leads to XSS attacks
- After escaping: `&lt;script&gt;alert(&#039;XSS&#039;)&lt;/script&gt;` (safe)

#### Scenario 2: Trusted content (may be left unescaped)

```html
<!-- Content generated by the system from a trusted source may be left unescaped -->
Title: {$title}
Description: {$description}
```

**When it is safe to skip escaping**:
- The content is generated by the system and does not come from user input
- The content has already been validated and sanitized
- The content source is fully trusted

#### Scenario 3: HTML content (needs special handling)

```html
<!-- If the variable contains HTML content, handle it according to the situation -->
<!-- Case 1: the HTML comes from user input, so it must be escaped -->
HTML submitted by the user: {$userHtml|escape}

<!-- Case 2: the HTML is system generated and needs to be rendered -->
System-generated HTML: {$systemHtml}
<!-- Note: make sure the content of $systemHtml is safe -->
```

**Best practices**:
- If the HTML comes from user input, it **must be escaped** (shown as plain text)
- If the HTML is system generated and needs to be rendered, it **may be left unescaped** (but the content must be safe)
- If users are allowed to submit HTML, process it with an HTML sanitizing library (such as HTMLPurifier) before output

### Escaping Implementation

The escaping feature is provided by the `filters` plugin:

```php
// Load the filters plugin
require_once 'plugins/filters.php';

// Or load it through the builtin plugin
require_once 'plugins/builtin.php';
```

**How escaping is implemented**:
```php
// Internal implementation
htmlspecialchars($var, ENT_QUOTES, 'UTF-8')
```

### Security Recommendations

1. **User input must be escaped**:
   ```html
   <!-- ✅ Correct: escape user input -->
   {$userInput|escape}
   
   <!-- ❌ Wrong: do not leave user input unescaped -->
   {$userInput}
   ```

2. **System content may be left unescaped**:
   ```html
   <!-- ✅ Acceptable: system-generated content -->
   {$systemTitle}
   {$systemDescription}
   ```

3. **Handle HTML content with care**:
   ```html
   <!-- ✅ Recommended: escape user HTML into plain text -->
   {$userHtml|escape}
   
   <!-- ⚠️ Careful: system HTML left unescaped (must be safe) -->
   {$systemHtml}
   ```

4. **Use filter chains**:
   ```html
   <!-- Multiple filters can be combined -->
   {$username|upper|escape}  <!-- uppercase first, then escape -->
   {$description|truncate:50|escape}  <!-- truncate first, then escape -->
   ```

### Common Mistakes

#### ❌ Wrong example 1: forgetting to escape user input

```html
<!-- Dangerous: user input left unescaped -->
Username: {$username}
Comment: {$comment}
```

**Risk**: if a user enters `<script>alert('XSS')</script>`, this leads to an XSS attack.

#### ✅ Correct example 1: escaping user input

```html
<!-- Safe: user input escaped -->
Username: {$username|escape}
Comment: {$comment|escape}
```

#### ❌ Wrong example 2: over-escaping system content

```html
<!-- Unnecessary: system content does not need escaping -->
Title: {$systemTitle|escape}
```

**Explanation**: although it causes no security problem, HTML entities (such as `&lt;`) will be displayed, affecting the visual result.

#### ✅ Correct example 2: leaving system content unescaped

```html
<!-- Correct: system content left unescaped -->
Title: {$systemTitle}
```

### Security Checklist

- [ ] Is all user input escaped with `|escape`?
- [ ] Is all data submitted through forms escaped?
- [ ] Are URL parameters and cookie data escaped?
- [ ] Is user data stored in the database escaped when output?
- [ ] Is HTML content handled according to its source (user input escaped, system generated may be left unescaped)?

## Best Practices

### Development Environment

```php
// The fully open mode (default) may be used for convenient debugging
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

### Production Environment

```php
// Recommended: whitelist mode
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

### High Security Requirements

```php
// Recommended: explicit passing mode
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### Untrusted Template Source

If the template source is untrusted, you must:

1. **Use explicit passing mode**:
   ```php
   $html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
       'user' => $user
   ]);
   ```

2. **Disable PHP code blocks** (where possible):
   - Filter the `<!--{php}-->` syntax during template parsing
   - Or use the template validation mechanism

3. **Strictly validate template paths**:
   - Make sure template files are inside the allowed directories
   - Use a whitelist mechanism to restrict which files may be included

## Security Checklist

- [ ] Does production use whitelist mode or explicit passing mode?
- [ ] Are template file permissions correct (read-only)?
- [ ] Are cache directory permissions correct (writable but access restricted)?
- [ ] Is the template path configuration correct?
- [ ] Are PHP code blocks disabled if the template source is untrusted?
- [ ] Are `includeTemplate()` or `getTemplateVars()` used instead of a direct `extract($GLOBALS)`?

## Output Escaping and Static Text

### What auto_escape Covers

When `$GLOBALS['siteConf']['auto_escape'] = true`:

- **Automatically escaped**: variable output syntax such as `{$var}` and `{$var|upper}` (only braces starting with `{$`)
- **Not escaped**: `{echo ...}`, `{LANG key}`, `{CONSTANT}`, `<!--{php}-->` blocks, and sub-template output from include
- **Unaffected**: ordinary curly braces in CSS/JS (`.a{color:red}`, `{a:1}`)—auto_escape only recognizes the `{$` prefix

### Static Text Preserved Verbatim

Static text in a template is output literally: `$total`, `\n`, `\t`, `${user}` and the like are not subject to PHP interpolation or escaping
(historical versions handed such text to heredoc interpolation, silently corrupting the content).

Note the exception: the `{$var}` form is the template variable output syntax (it is interpolated); if you need to output
the literal `{$` characters in text, use the `{echo '{'}` combination or reword the copy.

### Template Path and Cache Path

- Template names undergo traversal validation (components such as `../` are rejected), but a whitelist routing map is still recommended
  rather than concatenating request parameters directly into the template file name
- HTTP_HOST is sanitized against a whitelist before being joined into the compiled cache subdirectory; in production it is recommended to also
  pin the Host at the web server layer (such as an Nginx `server_name` check) or define a `PROJECT_NAME` constant
- A `$cacheDir` passed explicitly must be inside the `tplCacheBaseDir` configuration directory (the boundary check is enforced)

## More Information

- [Usage Guide](usage.md) - Detailed usage instructions
- [API Reference](api.md) - Complete API documentation
- [Syntax Reference](syntax.md) - Complete template syntax
- [Performance Optimization Guide](performance.md) - Performance optimization tips and best practices
