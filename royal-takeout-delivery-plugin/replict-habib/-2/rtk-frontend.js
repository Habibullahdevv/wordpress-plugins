(function() {
    'use strict';
    
    if (typeof RTK_CONFIG === 'undefined') {
        console.error('RTK: Configuration not loaded');
        return;
    }
    
    const CONFIG = RTK_CONFIG;
    const packages = CONFIG.packages || [];
    
    const state = {
        currentTab: 'packages',
        selectedPackage: null,
        selections: {},
        method: 'pickup',
        pickupDate: '',
        pickupTime: '',
        postcode: '',
        postcodeValid: false,
        specialInstructions: '',
        personal: {
            firstName: '',
            lastName: '',
            email: '',
            phone: ''
        },
        totals: {
            base: 0,
            extras: 0,
            delivery: 0
        },
        stripe: {
            instance: null,
            elements: null,
            cardElement: null
        },
        completedTabs: new Set()
    };
    
    const tabs = ['packages', 'starters', 'mains', 'sides', 'desserts', 'order-details', 'personal-info', 'payment'];
    
    function $(selector) {
        return document.querySelector(selector);
    }
    
    function $$(selector) {
        return Array.from(document.querySelectorAll(selector));
    }
    
    function money(amount) {
        return CONFIG.currencySymbol + parseFloat(amount || 0).toFixed(2);
    }
    
    function showTab(tabId) {
        state.currentTab = tabId;
        
        $$('.rtk-tab').forEach(tab => {
            tab.classList.toggle('active', tab.dataset.tab === tabId);
        });
        
        $$('.rtk-panel').forEach(panel => {
            panel.classList.toggle('active', panel.id === 'panel-' + tabId);
        });
        
        updateTabStates();
        updateSummary();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    
    function updateTabStates() {
        const currentIndex = tabs.indexOf(state.currentTab);
        
        $$('.rtk-tab').forEach(tab => {
            const tabIndex = tabs.indexOf(tab.dataset.tab);
            const isCompleted = state.completedTabs.has(tab.dataset.tab);
            const isAccessible = tabIndex <= currentIndex || isCompleted || (tabIndex === currentIndex + 1 && canProceedFromTab(state.currentTab));
            
            tab.classList.toggle('disabled', !isAccessible && tabIndex > 0);
        });
    }
    
    function canProceedFromTab(tabId) {
        switch (tabId) {
            case 'packages':
                return state.selectedPackage !== null;
            case 'starters':
            case 'mains':
            case 'sides':
            case 'desserts':
                return validateCategorySelection(tabId, false);
            case 'order-details':
                return validateOrderDetails(false);
            case 'personal-info':
                return validatePersonalInfo(false);
            default:
                return true;
        }
    }
    
    function validateCategorySelection(categoryId, showMessages) {
        if (!state.selectedPackage) return false;
        
        const category = state.selectedPackage.categories.find(c => c.id === categoryId);
        if (!category) return true;
        
        const selections = state.selections[categoryId] || {};
        const selectedCount = Object.keys(selections).length;
        const included = category.included || 0;
        
        if (selectedCount < included) {
            if (showMessages) {
                const validationEl = $(`#rtk-${categoryId}-validation`);
                if (validationEl) {
                    validationEl.classList.remove('rtk-hidden');
                    validationEl.textContent = `Please select at least ${included} ${category.name.toLowerCase()} (you have selected ${selectedCount}).`;
                }
            }
            return false;
        } else {
            const validationEl = $(`#rtk-${categoryId}-validation`);
            if (validationEl) {
                validationEl.classList.add('rtk-hidden');
            }
            return true;
        }
    }
    
    function initPackages() {
        const grid = $('#rtk-packages-grid');
        if (!grid) return;
        
        grid.innerHTML = '';
        
        packages.filter(pkg => pkg.enabled !== false).forEach(pkg => {
            const card = document.createElement('div');
            card.className = 'rtk-package-card';
            card.dataset.packageId = pkg.id;
            card.innerHTML = `
                <div class="rtk-package-name">${pkg.name}</div>
                <div class="rtk-package-desc">${pkg.description || ''}</div>
                <div class="rtk-package-price">${money(pkg.base_price)}</div>
            `;
            
            card.addEventListener('click', () => selectPackage(pkg));
            grid.appendChild(card);
        });
    }
    
    function selectPackage(pkg) {
        state.selectedPackage = pkg;
        state.selections = {};
        state.totals.base = parseFloat(pkg.base_price);
        
        $$('.rtk-package-card').forEach(card => {
            card.classList.toggle('selected', card.dataset.packageId === pkg.id);
        });
        
        $('#btn-packages-next').disabled = false;
        
        buildCategoryPanels();
        updateSummary();
    }
    
    function buildCategoryPanels() {
        if (!state.selectedPackage) return;
        
        const categoryMap = {
            'starters': 'starters',
            'mains': 'mains',
            'sides': 'sides',
            'desserts': 'desserts'
        };
        
        Object.keys(categoryMap).forEach(catKey => {
            const container = $(`#rtk-${catKey}-content`);
            if (!container) return;
            
            container.innerHTML = '';
            
            const category = state.selectedPackage.categories.find(c => c.id === catKey);
            if (!category) {
                container.innerHTML = '<p>No items available in this category.</p>';
                return;
            }
            
            const section = document.createElement('div');
            section.className = 'rtk-category-section';
            
            const header = document.createElement('div');
            header.className = 'rtk-category-header';
            header.innerHTML = `
                <div class="rtk-category-name">${category.name}</div>
                <div class="rtk-category-meta">
                    <span>Included: ${category.included}</span>
                    <span>Extra: ${money(category.extra_price)} each</span>
                </div>
            `;
            section.appendChild(header);
            
            if (category.subcategories && category.subcategories.length > 0) {
                category.subcategories.forEach(subcat => {
                    const subcatDiv = document.createElement('div');
                    subcatDiv.className = 'rtk-subcategory';
                    subcatDiv.innerHTML = `<div class="rtk-subcategory-name">${subcat.name}</div>`;
                    
                    const itemsGrid = document.createElement('div');
                    itemsGrid.className = 'rtk-items-grid';
                    
                    (subcat.items || []).forEach(item => {
                        const itemEl = createItemElement(item, category, subcat);
                        itemsGrid.appendChild(itemEl);
                    });
                    
                    subcatDiv.appendChild(itemsGrid);
                    section.appendChild(subcatDiv);
                });
            } else if (category.items && category.items.length > 0) {
                const itemsGrid = document.createElement('div');
                itemsGrid.className = 'rtk-items-grid';
                
                category.items.forEach(item => {
                    const itemEl = createItemElement(item, category, null);
                    itemsGrid.appendChild(itemEl);
                });
                
                section.appendChild(itemsGrid);
            }
            
            container.appendChild(section);
        });
    }
    
    function createItemElement(item, category, subcategory) {
        const itemEl = document.createElement('div');
        itemEl.className = 'rtk-item';
        itemEl.dataset.itemId = item.id;
        itemEl.dataset.categoryId = category.id;
        if (subcategory) {
            itemEl.dataset.subcategoryId = subcategory.id;
        }
        itemEl.textContent = item.name;
        
        itemEl.addEventListener('click', () => {
            toggleItem(item, category, subcategory, itemEl);
        });
        
        return itemEl;
    }
    
    function toggleItem(item, category, subcategory, element) {
        const catId = category.id;
        if (!state.selections[catId]) {
            state.selections[catId] = {};
        }
        
        const isSelected = !!state.selections[catId][item.id];
        
        if (isSelected) {
            delete state.selections[catId][item.id];
            element.classList.remove('selected');
        } else {
            state.selections[catId][item.id] = {
                item: item,
                category: category,
                subcategory: subcategory
            };
            element.classList.add('selected');
        }
        
        updateItemExtraStates(category);
        recalcTotals();
        updateSummary();
        validateCategorySelection(catId, true);
    }
    
    function updateItemExtraStates(category) {
        const catId = category.id;
        const selections = state.selections[catId] || {};
        const selectedCount = Object.keys(selections).length;
        const included = category.included || 0;
        
        let index = 0;
        Object.keys(selections).forEach(itemId => {
            const sel = selections[itemId];
            sel.isExtra = index >= included;
            index++;
        });
    }
    
    function recalcTotals() {
        if (!state.selectedPackage) {
            state.totals = { base: 0, extras: 0, delivery: 0 };
            return;
        }
        
        state.totals.base = parseFloat(state.selectedPackage.base_price);
        state.totals.extras = 0;
        
        state.selectedPackage.categories.forEach(category => {
            const selections = state.selections[category.id] || {};
            const selectedCount = Object.keys(selections).length;
            const included = category.included || 0;
            const extraPrice = parseFloat(category.extra_price || 0);
            
            if (selectedCount > included) {
                state.totals.extras += (selectedCount - included) * extraPrice;
            }
        });
        
        state.totals.delivery = state.method === 'delivery' ? parseFloat(CONFIG.deliveryFee || 0) : 0;
    }
    
    function updateSummary() {
        const total = state.totals.base + state.totals.extras + state.totals.delivery;
        
        $('#summary-package-name').textContent = state.selectedPackage ? state.selectedPackage.name : 'Select a package';
        $('#summary-base-price').textContent = state.totals.base.toFixed(2);
        $('#summary-extras-price').textContent = state.totals.extras.toFixed(2);
        $('#summary-delivery-price').textContent = state.totals.delivery.toFixed(2);
        $('#summary-grand-total').textContent = total.toFixed(2);
        $('#summary-total-price').textContent = total.toFixed(2);
        $('#pay-amount').textContent = total.toFixed(2);
        
        if (state.totals.extras > 0) {
            $('#summary-extras-label').textContent = '(includes extras)';
        } else {
            $('#summary-extras-label').textContent = '';
        }
        
        const deliveryRow = $('#summary-delivery-row');
        if (deliveryRow) {
            deliveryRow.style.display = state.method === 'delivery' ? 'flex' : 'none';
        }
        
        updateSummaryItems();
        updateSummaryOrderInfo();
    }
    
    function updateSummaryItems() {
        const container = $('#rtk-summary-items');
        if (!container) return;
        
        container.innerHTML = '';
        
        if (!state.selectedPackage) return;
        
        state.selectedPackage.categories.forEach(category => {
            const selections = state.selections[category.id] || {};
            const selectedItems = Object.values(selections);
            
            if (selectedItems.length === 0) return;
            
            const included = category.included || 0;
            const extraPrice = parseFloat(category.extra_price || 0);
            const extrasCount = Math.max(0, selectedItems.length - included);
            
            const section = document.createElement('div');
            section.className = 'rtk-summary-section';
            
            const header = document.createElement('div');
            header.className = 'rtk-summary-section-header';
            header.innerHTML = `
                <span>${category.name.toUpperCase()}</span>
                <span class="rtk-summary-section-meta">${extrasCount > 0 ? '+' + money(extrasCount * extraPrice) + ' applied' : 'Included in Package'}</span>
            `;
            section.appendChild(header);
            
            if (category.subcategories) {
                category.subcategories.forEach(subcat => {
                    const subcatItems = selectedItems.filter(s => s.subcategory && s.subcategory.id === subcat.id);
                    if (subcatItems.length === 0) return;
                    
                    const subcatEl = document.createElement('div');
                    subcatEl.className = 'rtk-summary-subcategory';
                    subcatEl.textContent = subcat.name;
                    section.appendChild(subcatEl);
                    
                    const itemsDiv = document.createElement('div');
                    itemsDiv.className = 'rtk-summary-items';
                    subcatItems.forEach((sel, idx) => {
                        const isExtra = idx >= Math.floor(included / category.subcategories.length);
                        const itemEl = document.createElement('span');
                        itemEl.className = 'rtk-summary-item' + (sel.isExtra ? ' extra' : '');
                        itemEl.innerHTML = sel.item.name + (sel.isExtra ? `<span class="extra-price">(+${money(extraPrice)})</span>` : '');
                        itemsDiv.appendChild(itemEl);
                    });
                    section.appendChild(itemsDiv);
                });
            } else {
                const itemsDiv = document.createElement('div');
                itemsDiv.className = 'rtk-summary-items';
                selectedItems.forEach((sel, idx) => {
                    const itemEl = document.createElement('span');
                    itemEl.className = 'rtk-summary-item' + (sel.isExtra ? ' extra' : '');
                    itemEl.innerHTML = sel.item.name + (sel.isExtra ? `<span class="extra-price">(+${money(extraPrice)})</span>` : '');
                    itemsDiv.appendChild(itemEl);
                });
                section.appendChild(itemsDiv);
            }
            
            container.appendChild(section);
        });
    }
    
    function updateSummaryOrderInfo() {
        const infoBox = $('#rtk-summary-order-info');
        if (!infoBox) return;
        
        const tabIndex = tabs.indexOf(state.currentTab);
        
        if (tabIndex >= tabs.indexOf('order-details')) {
            infoBox.classList.remove('rtk-hidden');
            $('#summary-method').textContent = state.method === 'delivery' ? 'Delivery' : 'Pick-up';
            $('#summary-date').textContent = state.pickupDate ? formatDate(state.pickupDate) : '-';
            $('#summary-time').textContent = state.pickupTime || '-';
            
            if (state.specialInstructions) {
                $('#summary-notes-wrap').classList.remove('rtk-hidden');
                $('#summary-notes').textContent = state.specialInstructions;
            } else {
                $('#summary-notes-wrap').classList.add('rtk-hidden');
            }
        } else {
            infoBox.classList.add('rtk-hidden');
        }
        
        if (tabIndex >= tabs.indexOf('personal-info') && state.personal.email) {
            $('#summary-contact-wrap').classList.remove('rtk-hidden');
            $('#summary-contact').innerHTML = state.personal.email + '<br>' + state.personal.phone;
        } else {
            $('#summary-contact-wrap').classList.add('rtk-hidden');
        }
    }
    
    function formatDate(dateStr) {
        if (!dateStr) return '';
        const date = new Date(dateStr + 'T00:00:00');
        return date.toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }
    
    function initMethodToggle() {
        $$('.rtk-method-card').forEach(card => {
            card.addEventListener('click', () => {
                state.method = card.dataset.method;
                
                $$('.rtk-method-card').forEach(c => c.classList.toggle('selected', c === card));
                
                const deliveryCheck = $('#rtk-delivery-check');
                const timeLabel = $('#rtk-time-label');
                const timeWindow = $('#rtk-time-window');
                
                if (state.method === 'delivery') {
                    deliveryCheck.classList.remove('rtk-hidden');
                    timeLabel.textContent = 'Delivery Time';
                    timeWindow.textContent = CONFIG.deliveryWindow;
                } else {
                    deliveryCheck.classList.add('rtk-hidden');
                    timeLabel.textContent = 'Collection Time';
                    timeWindow.textContent = CONFIG.collectionWindow;
                }
                
                recalcTotals();
                updateSummary();
            });
        });
    }
    
    function initDateTimePickers() {
        const dateInput = $('#rtk-pickup-date');
        const timeSelect = $('#rtk-pickup-time');
        
        if (dateInput) {
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            dateInput.min = tomorrow.toISOString().split('T')[0];
            
            dateInput.addEventListener('change', () => {
                state.pickupDate = dateInput.value;
                buildTimeOptions();
                updateSummary();
                validateOrderDetails(false);
            });
        }
        
        if (timeSelect) {
            timeSelect.addEventListener('change', () => {
                state.pickupTime = timeSelect.value;
                updateSummary();
                validateOrderDetails(false);
            });
        }
    }
    
    function buildTimeOptions() {
        const timeSelect = $('#rtk-pickup-time');
        if (!timeSelect) return;
        
        timeSelect.innerHTML = '<option value="">Select pickup time</option>';
        
        if (!state.pickupDate) return;
        
        const slots = CONFIG.timeSlots || [];
        const now = new Date();
        const selectedDate = new Date(state.pickupDate + 'T00:00:00');
        const isToday = now.toDateString() === selectedDate.toDateString();
        
        slots.forEach(slot => {
            if (!slot) return;
            
            let allowed = true;
            if (isToday) {
                const [h, m] = slot.split(':').map(Number);
                const slotTime = new Date(selectedDate);
                slotTime.setHours(h, m, 0, 0);
                allowed = slotTime > now;
            }
            
            if (allowed) {
                const option = document.createElement('option');
                option.value = slot;
                option.textContent = slot;
                timeSelect.appendChild(option);
            }
        });
    }
    
    function initPostcodeCheck() {
        const postcodeInput = $('#rtk-postcode');
        const checkBtn = $('#rtk-check-postcode');
        
        if (checkBtn && postcodeInput) {
            checkBtn.addEventListener('click', () => {
                state.postcode = postcodeInput.value.trim();
                validatePostcode(true);
            });
            
            postcodeInput.addEventListener('input', () => {
                state.postcode = postcodeInput.value.trim();
                validatePostcode(false);
            });
            
            postcodeInput.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    state.postcode = postcodeInput.value.trim();
                    validatePostcode(true);
                }
            });
        }
    }
    
    function validatePostcode(showMessages) {
        const errorEl = $('#error-postcode');
        const successEl = $('#success-postcode');
        const postcodeInput = $('#rtk-postcode');
        
        if (state.method !== 'delivery') {
            state.postcodeValid = true;
            if (errorEl) errorEl.textContent = '';
            if (successEl) successEl.textContent = '';
            if (postcodeInput) postcodeInput.classList.remove('rtk-validation-error', 'rtk-validation-success');
            return true;
        }
        
        if (!state.postcode) {
            state.postcodeValid = false;
            if (showMessages && errorEl) errorEl.textContent = 'Please enter a postcode.';
            if (successEl) successEl.textContent = '';
            if (postcodeInput) postcodeInput.classList.add('rtk-validation-error');
            if (postcodeInput) postcodeInput.classList.remove('rtk-validation-success');
            return false;
        }
        
        const pattern = CONFIG.postcodeRegex || '/^[A-Z]{1,2}[0-9]/i';
        const match = pattern.match(/^\/(.+)\/([a-z]*)$/i);
        let isValid = true;
        
        if (match) {
            try {
                const regex = new RegExp(match[1], match[2]);
                isValid = regex.test(state.postcode);
            } catch (e) {
                isValid = true;
            }
        }
        
        state.postcodeValid = isValid;
        
        if (isValid) {
            if (errorEl) errorEl.textContent = '';
            if (successEl) successEl.textContent = 'Delivery is available for this postcode.';
            if (postcodeInput) postcodeInput.classList.remove('rtk-validation-error');
            if (postcodeInput) postcodeInput.classList.add('rtk-validation-success');
        } else if (showMessages) {
            if (errorEl) errorEl.textContent = 'We do not deliver to this postcode.';
            if (successEl) successEl.textContent = '';
            if (postcodeInput) postcodeInput.classList.add('rtk-validation-error');
            if (postcodeInput) postcodeInput.classList.remove('rtk-validation-success');
        }
        
        return isValid;
    }
    
    function validateOrderDetails(showMessages) {
        let valid = true;
        
        const dateInput = $('#rtk-pickup-date');
        const timeSelect = $('#rtk-pickup-time');
        const dateError = $('#error-pickup-date');
        const timeError = $('#error-pickup-time');
        
        if (!state.pickupDate) {
            valid = false;
            if (showMessages && dateError) dateError.textContent = 'Please select a date.';
            if (dateInput) dateInput.classList.add('rtk-validation-error');
        } else {
            if (dateError) dateError.textContent = '';
            if (dateInput) dateInput.classList.remove('rtk-validation-error');
        }
        
        if (!state.pickupTime) {
            valid = false;
            if (showMessages && timeError) timeError.textContent = 'Please select a time.';
            if (timeSelect) timeSelect.classList.add('rtk-validation-error');
        } else {
            if (timeError) timeError.textContent = '';
            if (timeSelect) timeSelect.classList.remove('rtk-validation-error');
        }
        
        if (state.method === 'delivery' && !validatePostcode(showMessages)) {
            valid = false;
        }
        
        return valid;
    }
    
    function validatePhoneNumber(phone) {
        if (!phone || !phone.trim()) return false;
        
        const pattern = CONFIG.phoneRegex || '/^(?:(?:\+44)|(?:0))(?:\d\s?){9,10}$/';
        const match = pattern.match(/^\/(.+)\/([a-z]*)$/i);
        
        if (match) {
            try {
                const regex = new RegExp(match[1], match[2]);
                return regex.test(phone);
            } catch (e) {
                return true;
            }
        }
        
        return true;
    }
    
    function validatePersonalInfo(showMessages) {
        let valid = true;
        
        const fields = [
            { id: 'first-name', key: 'firstName', label: 'First name', input: 'rtk-first-name' },
            { id: 'last-name', key: 'lastName', label: 'Last name', input: 'rtk-last-name' },
            { id: 'email', key: 'email', label: 'Email', input: 'rtk-email' },
            { id: 'phone', key: 'phone', label: 'Phone number', input: 'rtk-phone' }
        ];
        
        fields.forEach(field => {
            const errorEl = $(`#error-${field.id}`);
            const inputEl = $(`#${field.input}`);
            const value = state.personal[field.key];
            
            if (!value || !value.trim()) {
                valid = false;
                if (showMessages && errorEl) errorEl.textContent = `${field.label} is required.`;
                if (inputEl) inputEl.classList.add('rtk-validation-error');
            } else if (field.key === 'email' && !/^\S+@\S+\.\S+$/.test(value)) {
                valid = false;
                if (showMessages && errorEl) errorEl.textContent = 'Please enter a valid email.';
                if (inputEl) inputEl.classList.add('rtk-validation-error');
            } else if (field.key === 'phone' && !validatePhoneNumber(value)) {
                valid = false;
                if (showMessages && errorEl) errorEl.textContent = 'Please enter a valid UK phone number (e.g., +441234567890 or 01234567890).';
                if (inputEl) inputEl.classList.add('rtk-validation-error');
            } else {
                if (errorEl) errorEl.textContent = '';
                if (inputEl) inputEl.classList.remove('rtk-validation-error');
            }
        });
        
        return valid;
    }
    
    function initPersonalInputs() {
        const inputs = [
            { id: 'rtk-first-name', key: 'firstName' },
            { id: 'rtk-last-name', key: 'lastName' },
            { id: 'rtk-email', key: 'email' },
            { id: 'rtk-phone', key: 'phone' }
        ];
        
        inputs.forEach(input => {
            const el = $(`#${input.id}`);
            if (el) {
                el.addEventListener('input', () => {
                    state.personal[input.key] = el.value;
                    validatePersonalInfo(false);
                });
            }
        });
        
        const specialEl = $('#rtk-special-instructions');
        if (specialEl) {
            specialEl.addEventListener('input', () => {
                state.specialInstructions = specialEl.value;
            });
        }
    }
    
    function initStripe() {
        if (!CONFIG.stripePublicKey) {
            console.warn('RTK: Stripe public key not configured');
            return;
        }
        
        if (typeof Stripe === 'undefined') {
            console.error('RTK: Stripe.js not loaded');
            return;
        }
        
        state.stripe.instance = Stripe(CONFIG.stripePublicKey);
        state.stripe.elements = state.stripe.instance.elements();
        state.stripe.cardElement = state.stripe.elements.create('card', {
            style: {
                base: {
                    fontSize: '16px',
                    color: '#32325d',
                    fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
                    '::placeholder': {
                        color: '#aab7c4'
                    }
                },
                invalid: {
                    color: '#fa755a',
                    iconColor: '#fa755a'
                }
            },
            hidePostalCode: true
        });
        
        const cardContainer = $('#rtk-card-element');
        if (cardContainer) {
            state.stripe.cardElement.mount('#rtk-card-element');
            
            state.stripe.cardElement.on('change', (event) => {
                const errorEl = $('#error-payment');
                if (errorEl) {
                    errorEl.textContent = event.error ? event.error.message : '';
                }
            });
        }
    }
    
    function initNavigation() {
        $('#btn-packages-next')?.addEventListener('click', () => {
            if (state.selectedPackage) {
                state.completedTabs.add('packages');
                showTab('starters');
            }
        });
        
        $('#btn-starters-prev')?.addEventListener('click', () => showTab('packages'));
        $('#btn-starters-next')?.addEventListener('click', () => {
            if (validateCategorySelection('starters', true)) {
                state.completedTabs.add('starters');
                showTab('mains');
            }
        });
        
        $('#btn-mains-prev')?.addEventListener('click', () => showTab('starters'));
        $('#btn-mains-next')?.addEventListener('click', () => {
            if (validateCategorySelection('mains', true)) {
                state.completedTabs.add('mains');
                showTab('sides');
            }
        });
        
        $('#btn-sides-prev')?.addEventListener('click', () => showTab('mains'));
        $('#btn-sides-next')?.addEventListener('click', () => {
            if (validateCategorySelection('sides', true)) {
                state.completedTabs.add('sides');
                showTab('desserts');
            }
        });
        
        $('#btn-desserts-prev')?.addEventListener('click', () => showTab('sides'));
        $('#btn-desserts-next')?.addEventListener('click', () => {
            if (validateCategorySelection('desserts', true)) {
                state.completedTabs.add('desserts');
                showTab('order-details');
            }
        });
        
        $('#btn-order-prev')?.addEventListener('click', () => showTab('desserts'));
        $('#btn-order-next')?.addEventListener('click', () => {
            if (validateOrderDetails(true)) {
                state.completedTabs.add('order-details');
                showTab('personal-info');
            }
        });
        
        $('#btn-personal-prev')?.addEventListener('click', () => showTab('order-details'));
        $('#btn-personal-next')?.addEventListener('click', () => {
            if (validatePersonalInfo(true)) {
                state.completedTabs.add('personal-info');
                showTab('payment');
            }
        });
        
        $('#btn-payment-prev')?.addEventListener('click', () => showTab('personal-info'));
        
        $('#rtk-edit-cart')?.addEventListener('click', () => showTab('packages'));
        
        $$('.rtk-tab').forEach(tab => {
            tab.addEventListener('click', () => {
                if (!tab.classList.contains('disabled')) {
                    showTab(tab.dataset.tab);
                }
            });
        });
    }
    
    function initPayment() {
        const payBtn = $('#btn-pay');
        if (!payBtn) return;
        
        payBtn.addEventListener('click', async () => {
            if (!state.stripe.instance || !state.stripe.cardElement) {
                showPaymentError('Payment system not ready. Please refresh the page.');
                return;
            }
            
            if (!validateOrderDetails(true)) {
                showTab('order-details');
                return;
            }
            
            if (!validatePersonalInfo(true)) {
                showTab('personal-info');
                return;
            }
            
            const errorEl = $('#error-payment');
            if (errorEl) errorEl.textContent = '';
            
            payBtn.disabled = true;
            const originalText = payBtn.innerHTML;
            payBtn.innerHTML = '<span class="rtk-loading"></span> Processing...';
            
            try {
                const orderData = buildOrderPayload();
                
                const intentResponse = await ajax('rtk_create_intent', { order: JSON.stringify(orderData) });
                
                const result = await state.stripe.instance.confirmCardPayment(intentResponse.clientSecret, {
                    payment_method: {
                        card: state.stripe.cardElement,
                        billing_details: {
                            name: `${state.personal.firstName} ${state.personal.lastName}`,
                            email: state.personal.email
                        }
                    }
                });
                
                if (result.error) {
                    throw new Error(result.error.message || 'Payment failed.');
                }
                
                if (!result.paymentIntent || result.paymentIntent.status !== 'succeeded') {
                    throw new Error('Payment was not completed.');
                }
                
                const saveResponse = await ajax('rtk_save_order', {
                    order: JSON.stringify(orderData),
                    payment_intent_id: intentResponse.paymentIntentId
                });
                
                showSuccessMessage(saveResponse.orderId, saveResponse.total);
                
            } catch (error) {
                console.error('Payment error:', error);
                showPaymentError(error.message || 'Payment failed. Please try again.');
                payBtn.disabled = false;
                payBtn.innerHTML = originalText;
            }
        });
    }
    
    function showPaymentError(message) {
        const errorEl = $('#error-payment');
        if (errorEl) errorEl.textContent = message;
    }
    
    function showSuccessMessage(orderId, total) {
        const panel = $('#panel-payment');
        if (!panel) return;
        
        panel.innerHTML = `
            <div class="rtk-success-message">
                <h2>Thank you for your order!</h2>
                <p>Your order has been confirmed and a confirmation email has been sent to <strong>${state.personal.email}</strong>.</p>
                <p><strong>Order ID:</strong> #${orderId}</p>
                <p><strong>Total Paid:</strong> ${money(total)}</p>
                <p style="margin-top: 20px;">We look forward to serving you!</p>
            </div>
        `;
    }
    
    function buildOrderPayload() {
        const items = [];
        
        if (state.selectedPackage) {
            state.selectedPackage.categories.forEach(category => {
                const selections = state.selections[category.id] || {};
                const included = category.included || 0;
                const extraPrice = parseFloat(category.extra_price || 0);
                let index = 0;
                
                Object.values(selections).forEach(sel => {
                    const isExtra = index >= included;
                    items.push({
                        category_name: category.name,
                        subcategory_name: sel.subcategory ? sel.subcategory.name : null,
                        item_name: sel.item.name,
                        is_extra: isExtra ? 1 : 0,
                        unit_price: isExtra ? extraPrice : 0
                    });
                    index++;
                });
            });
        }
        
        recalcTotals();
        const total = state.totals.base + state.totals.extras + state.totals.delivery;
        
        return {
            method: state.method,
            pickup_date: state.pickupDate,
            pickup_time: state.pickupTime,
            delivery_postcode: state.postcode,
            special_instructions: state.specialInstructions,
            personal: {
                first_name: state.personal.firstName,
                last_name: state.personal.lastName,
                email: state.personal.email,
                phone: state.personal.phone
            },
            package: {
                name: state.selectedPackage ? state.selectedPackage.name : '',
                base_price: state.totals.base
            },
            totals: {
                base: state.totals.base,
                extras: state.totals.extras,
                delivery: state.totals.delivery,
                total: total
            },
            items: items
        };
    }
    
    function ajax(action, payload) {
        const formData = new FormData();
        formData.append('action', action);
        formData.append('nonce', CONFIG.nonce);
        
        Object.keys(payload || {}).forEach(key => {
            formData.append(key, payload[key]);
        });
        
        return fetch(CONFIG.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (!data || !data.success) {
                throw new Error(data?.data?.message || 'Request failed.');
            }
            return data.data;
        });
    }
    
    function init() {
        const app = $('#rtk-app');
        if (!app) return;
        
        initPackages();
        initMethodToggle();
        initDateTimePickers();
        initPostcodeCheck();
        initPersonalInputs();
        initNavigation();
        initStripe();
        initPayment();
        
        updateSummary();
    }
    
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();