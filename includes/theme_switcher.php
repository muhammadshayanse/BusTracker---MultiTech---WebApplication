<?php /* Theme Switcher — include before </body> on every admin page */ ?>

<!-- ── Theme Switcher Floating Button ── -->
<div id="themeSwitcher">
    <div id="themePalette">
        <div class="tp-title"><i class="fas fa-palette me-1"></i> Choose Theme</div>
        <button class="theme-opt" data-theme=""           onclick="applyTheme('')">
            <div class="theme-dot" style="background:linear-gradient(135deg,#fff,#EF4444)"></div>
            <div><div class="theme-opt-name">Red & White</div><div class="theme-opt-desc">Default light</div></div>
        </button>
        <button class="theme-opt" data-theme="dark-theme" onclick="applyTheme('dark-theme')">
            <div class="theme-dot" style="background:linear-gradient(135deg,#1A1A1A,#EF4444)"></div>
            <div><div class="theme-opt-name">Dark Red</div><div class="theme-opt-desc">Black & red</div></div>
        </button>
        <button class="theme-opt" data-theme="theme-ocean" onclick="applyTheme('theme-ocean')">
            <div class="theme-dot" style="background:linear-gradient(135deg,#0A0F1E,#3B82F6)"></div>
            <div><div class="theme-opt-name">Ocean Blue</div><div class="theme-opt-desc">Deep navy</div></div>
        </button>
        <button class="theme-opt" data-theme="theme-emerald" onclick="applyTheme('theme-emerald')">
            <div class="theme-dot" style="background:linear-gradient(135deg,#061412,#10B981)"></div>
            <div><div class="theme-opt-name">Emerald</div><div class="theme-opt-desc">Dark green</div></div>
        </button>
        <button class="theme-opt" data-theme="theme-purple" onclick="applyTheme('theme-purple')">
            <div class="theme-dot" style="background:linear-gradient(135deg,#0D0A1A,#8B5CF6)"></div>
            <div><div class="theme-opt-name">Royal Purple</div><div class="theme-opt-desc">Deep violet</div></div>
        </button>
        <button class="theme-opt" data-theme="theme-sunset" onclick="applyTheme('theme-sunset')">
            <div class="theme-dot" style="background:linear-gradient(135deg,#120A02,#F97316)"></div>
            <div><div class="theme-opt-name">Sunset</div><div class="theme-opt-desc">Warm orange</div></div>
        </button>
        <button class="theme-opt" data-theme="theme-arctic" onclick="applyTheme('theme-arctic')">
            <div class="theme-dot" style="background:linear-gradient(135deg,#0EA5E9,#38BDF8)"></div>
            <div><div class="theme-opt-name">Arctic</div><div class="theme-opt-desc">Sky blue light</div></div>
        </button>
    </div>
    <button id="themeToggleBtn" onclick="togglePalette()" title="Change Theme">
        <i class="fas fa-palette"></i>
    </button>
</div>

<script>
(function(){
    var THEME_KEY = 'krb_admin_theme';
    var ALL_THEMES = ['dark-theme','theme-ocean','theme-emerald','theme-purple','theme-sunset','theme-arctic'];
    var ACCENT = {
        '':              '#EF4444',
        'dark-theme':    '#EF4444',
        'theme-ocean':   '#3B82F6',
        'theme-emerald': '#10B981',
        'theme-purple':  '#8B5CF6',
        'theme-sunset':  '#F97316',
        'theme-arctic':  '#0EA5E9'
    };

    window.applyTheme = function(cls) {
        ALL_THEMES.forEach(function(t){ document.body.classList.remove(t); });
        if (cls) document.body.classList.add(cls);
        localStorage.setItem(THEME_KEY, cls);
        // Update active state on buttons
        document.querySelectorAll('.theme-opt').forEach(function(btn){
            btn.classList.toggle('active', btn.dataset.theme === cls);
        });
        // Update toggle button color
        var c = ACCENT[cls] || '#EF4444';
        var btn = document.getElementById('themeToggleBtn');
        if (btn) btn.style.background = 'linear-gradient(135deg,' + c + ',' + c + 'cc)';
        closePalette();
    };

    window.togglePalette = function() {
        document.getElementById('themePalette').classList.toggle('open');
    };
    window.closePalette = function() {
        document.getElementById('themePalette').classList.remove('open');
    };

    // Close on outside click
    document.addEventListener('click', function(e){
        var sw = document.getElementById('themeSwitcher');
        if (sw && !sw.contains(e.target)) closePalette();
    });

    // Restore saved theme and mark active button
    var saved = localStorage.getItem(THEME_KEY) || '';
    ALL_THEMES.forEach(function(t){ document.body.classList.remove(t); });
    if (saved) document.body.classList.add(saved);
    document.querySelectorAll('.theme-opt').forEach(function(btn){
        btn.classList.toggle('active', btn.dataset.theme === saved);
    });
    var c = ACCENT[saved] || '#EF4444';
    var toggleBtn = document.getElementById('themeToggleBtn');
    if (toggleBtn) toggleBtn.style.background = 'linear-gradient(135deg,' + c + ',' + c + 'cc)';
})();
</script>
