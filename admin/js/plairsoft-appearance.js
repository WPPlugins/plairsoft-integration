/* Apariencia: la vista previa se actualiza al cambiar cada ajuste, sin guardar. */
(function(){
    // CSS variable live update on BOTH previews
    document.querySelectorAll('.ps-live').forEach(function(el){
        el.addEventListener('input',function(){
            var v = this.value + (this.dataset.suffix || '');
            ['pv-root','pv-root-mobile'].forEach(function(id){
                var r = document.getElementById(id);
                if (r) r.style.setProperty(el.dataset.var, v);
            });
        });
    });
    // Layout toggle — show/hide preview + grid-only sections
    document.querySelectorAll('.ps-layout').forEach(function(r){
        r.addEventListener('change',function(){
            var val = this.value;
            document.querySelectorAll('.pv-layout-grid,.pv-layout-list,.pv-layout-calendar').forEach(function(el){ el.style.display = 'none'; });
            document.querySelectorAll('.pv-layout-' + val).forEach(function(el){ el.style.display = ''; });
            document.querySelectorAll('.plairsoft-admin__layout-option').forEach(function(el){ el.classList.remove('plairsoft-admin__layout-option--active'); });
            this.closest('.plairsoft-admin__layout-option').classList.add('plairsoft-admin__layout-option--active');
            // Show/hide grid-only settings
            document.querySelectorAll('.ps-grid-only').forEach(function(el){ el.style.display = val === 'grid' ? '' : 'none'; });
        });
    });
    // Checkbox toggle
    document.querySelectorAll('.ps-toggle').forEach(function(cb){
        cb.addEventListener('change',function(){
            var show = this.checked;
            document.querySelectorAll('.' + this.dataset.target).forEach(function(el){ el.style.display = show ? '' : 'none'; });
        });
    });
    // Card design picker — switch preview + design-specific options
    document.querySelectorAll('.ps-card-design').forEach(function(r){
        r.addEventListener('change',function(){
            var val = this.value;
            // Preview
            document.querySelectorAll('.pv-design').forEach(function(el){ el.style.display = 'none'; });
            document.querySelectorAll('.pv-design-' + val).forEach(function(el){ el.style.display = ''; });
            // Active class
            this.closest('.plairsoft-admin__layout-picker').querySelectorAll('.plairsoft-admin__layout-option').forEach(function(el){ el.classList.remove('plairsoft-admin__layout-option--active'); });
            this.closest('.plairsoft-admin__layout-option').classList.add('plairsoft-admin__layout-option--active');
            // Design-specific options
            document.querySelectorAll('.ps-design-opts').forEach(function(el){ el.style.display = 'none'; });
            document.querySelectorAll('.ps-design-opts-' + val).forEach(function(el){ el.style.display = ''; });
        });
    });
    // Style picker (mini radio groups) — update active class + preview cards
    document.querySelectorAll('.ps-style-change').forEach(function(r){
        r.addEventListener('change',function(){
            // Active class on picker
            this.closest('.plairsoft-admin__mini-picker').querySelectorAll('.plairsoft-admin__mini-option').forEach(function(o){ o.classList.remove('plairsoft-admin__mini-option--active'); });
            this.closest('.plairsoft-admin__mini-option').classList.add('plairsoft-admin__mini-option--active');
            // Update preview card classes
            var prefix = this.dataset.classPrefix;
            var targetClass = this.dataset.targetClass;
            if (prefix && targetClass) {
                document.querySelectorAll('.' + targetClass).forEach(function(card){
                    // Remove all classes with this prefix
                    var toRemove = [];
                    card.classList.forEach(function(c){ if (c.indexOf(prefix) === 0) toRemove.push(c); });
                    toRemove.forEach(function(c){ card.classList.remove(c); });
                    card.classList.add(prefix + r.value);
                });
            }
        });
    });
})();
