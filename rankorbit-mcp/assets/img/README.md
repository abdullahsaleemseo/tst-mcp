# TST MCP icons

The plugin loads these files by name, so replace the images and keep the names:

| File | Size | Used for |
|------|------|----------|
| `icon-sm.png` | 96 x 96 PNG, transparent background | Logo in the TST MCP admin header, plugin details icon |
| `icon-xs.png` | 32 x 32 PNG, transparent background | WordPress admin menu icon (shown at 20 x 20) |

To build both from the main TST MCP logo, run from the repository root:

```bash
python3 tools/make-icons.py path/to/tst-mcp-logo.png
```

The other images here (`claude.png`, `cursor.png`, `gpt.png`, `antigravity.png`) are AI client logos used on the Connection screen; leave them as they are.
