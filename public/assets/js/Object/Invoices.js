import { Core } from "../Core/Core.js";
import { DynamicTable } from "../ui/DynamicTable.js";
import { UI } from "../ui/UI.js";

export default class Invoices extends Core {
    idName = "id";

    list() {
        this.actions = [
            {
                label: "Ajouter une facture",
                className: "m-btn m-btn--primary",
                callback: () => this.form(),
            },
        ];

        this.callAction("list", {}, {
            callback: (json) => {
                if (!json.success) return;

                const isDraft = (invoice) => (
                    String(invoice.status || "").trim().toLowerCase() === "draft"
                );

                const table = this.table = new DynamicTable("invoices-table", {
                    searchInput: this.bodyRef.invoices_search,
                    filters: { status: this.bodyRef.invoices_status },
                    actions: [
                        {
                            name: "edit",
                            label: "Modifier le brouillon",
                            icon: "bi-pencil-fill",
                            visible: (invoice) => isDraft(invoice) && invoice.can_edit !== false,
                        },
                        {
                            name: "delete",
                            label: "Supprimer le brouillon",
                            icon: "bi-trash3-fill",
                            visible: (invoice) => isDraft(invoice)
                                && (invoice.api_mode === true ? invoice.can_delete === true : invoice.can_delete !== false),
                        },
                        {
                            name: "view",
                            label: "Voir la facture",
                            icon: "bi-eye-fill",
                            visible: (invoice) => !isDraft(invoice)
                                || (invoice.api_mode === true && invoice.can_edit === false),
                        },
                    ],
                    formatters: {
                        status: (value) => {
                            const label = {
                                draft: "Brouillon",
                                issued: "Émise",
                                cancelled: "Annulée",
                            }[value] || String(value ?? "");
                            const className = value === "draft" ? "is-inactive" : "is-active";
                            const badge = document.createElement("span");
                            badge.classList.add("status-badge", className);
                            badge.textContent = label;
                            return badge;
                        },
                    },
                });

                table.on("edit", (event) => this.form(event.detail.id));
                table.on("delete", (event) => this.confirmDelete(event.detail.id));
                table.on("view", (event) => this.view(event.detail.id));
            },
        });
    }

    form(id = null, { refresh = false, windowRecord = null } = {}) {
        this.actions = this.formActions(id);

        this.callAction("form", { id }, {
            refresh,
            windowId: windowRecord?.id || null,
            callback: (json) => {
                if (!json.success) {
                    UI.toast(json.error.message, "error");
                    return;
                }

                const form = this.bodyRef.invoice_form;
                const lines = this.bodyRef.invoice_lines;
                const apiMode = json.data?.api_mode === true;
                const apiWritable = json.data?.api_writable === true;
                const apiCanIssue = json.data?.api_can_issue === true;
                if (apiMode && !apiWritable) form.inert = true;
                const record = this.resolveWindowRecord(form.closest(".window")?.id);
                if (record) {
                    record.actions = this.formActions(id, { apiMode, apiWritable, apiCanIssue });
                    this.renderWindowFooter(record);
                }

                form.addEventListener("submit", (event) => {
                    event.preventDefault();
                    this.save();
                });

                lines.querySelectorAll(".invoice-line-row").forEach((row) => this.bindLine(row));

                if (!lines.querySelector(".invoice-line-row")) {
                    this.addLine();
                }

                this.bodyRef.add_invoice_line.addEventListener("click", () => this.addLine());
                this.bindClientDetails();
                this.bindPaymentTerms();
                this.bindBusinessReference();
                this.recalculate();
                this.applyApiPersistedTotals(form);
            },
        });
    }

    formActions(id = null, { apiMode = false, apiWritable = true, apiCanIssue = false } = {}) {
        const actions = [];

        if (id && !apiMode) {
            actions.push({
                label: "Supprimer le brouillon",
                className: "m-btn m-btn--outline",
                icon: "bi-trash3-fill",
                callback: (record) => this.confirmDelete(id, record),
            });
        }

        if (!apiMode || apiWritable) actions.push({
            label: "Enregistrer le brouillon",
            className: "m-btn m-btn--primary",
            icon: "bi-floppy",
            callback: () => this.save(),
        });

        if (id && (!apiMode || apiCanIssue)) {
            actions.push({
                label: "Émettre la facture",
                className: "m-btn m-btn--primary",
                icon: "bi-send-check",
                callback: (record) => this.issue(id, record, apiMode),
            });
        }

        return actions;
    }

    addLine() {
        const row = document.createElement("div");
        const rawTaxRate = String(this.bodyRef.invoice_form.dataset.defaultTaxRate || "");
        const defaultTaxRate = /^\d{1,3}(?:\.\d{1,2})?$/.test(rawTaxRate) && Number(rawTaxRate) <= 100
            ? rawTaxRate
            : "20";

        row.className = "invoice-line-row";
        row.innerHTML = `
            <div class="invoice-line">
                <span class="line-position"></span>
                <input name="label" placeholder="Désignation">
                <input name="description" placeholder="Description">
                <input name="quantity" type="number" min="0.001" step="0.001" value="1">
                <select name="unit">
                    <option value="unité">unité</option>
                    <option value="heure">heure</option>
                    <option value="jour">jour</option>
                    <option value="forfait">forfait</option>
                    <option value="mois">mois</option>
                </select>
                <input name="unit_price_excl_tax" type="number" min="0" step="0.01" value="0">
                <input name="tax_rate" type="number" min="0" step="0.01" value="20">
                <strong class="line-total">0,00 €</strong>
                <div class="line-actions">
                    <button type="button" class="invoice-discount-toggle">+ Remise</button>
                    <button type="button" class="invoice-line-delete" aria-label="Supprimer cette ligne">×</button>
                </div>
            </div>
            <div class="invoice-line-facturx">
                <label>Unité normalisée
                    <select name="unit_code">
                        <option value="">À compléter avant émission</option>
                        <option value="C62">Unité (C62)</option><option value="HUR">Heure (HUR)</option>
                        <option value="DAY">Jour (DAY)</option><option value="LS">Forfait (LS)</option><option value="MON">Mois (MON)</option>
                    </select>
                </label>
                <label>Catégorie TVA
                    <select name="tax_category_code">
                        <option value="">À compléter avant émission</option><option value="S">S — TVA taxable</option><option value="Z">Z — taux zéro</option>
                    </select>
                </label>
            </div>
            <div class="invoice-discount" hidden>
                <span class="invoice-discount__title">Remise</span>
                <label>
                    <span>Type</span>
                    <select name="discount_type">
                        <option value="">Aucune remise</option>
                        <option value="percentage">Pourcentage</option>
                        <option value="fixed">Montant fixe</option>
                    </select>
                </label>
                <label>
                    <span>Valeur</span>
                    <div class="invoice-discount__value">
                        <input name="discount_value" type="number" min="0" step="0.01" value="0">
                        <span class="discount-suffix">%</span>
                    </div>
                </label>
                <label class="invoice-discount__comment">
                    <span>Commentaire de remise</span>
                    <input name="discount_note" maxlength="255" placeholder="Ex. geste commercial">
                </label>
                <span class="invoice-discount__amount">
                    Montant déduit : <strong class="line-discount-amount">0,00 €</strong>
                </span>
                <button type="button" class="invoice-discount-remove">Retirer la remise</button>
            </div>
        `;

        const taxRateInput = row.querySelector('[name="tax_rate"]');
        if (taxRateInput) taxRateInput.value = defaultTaxRate;

        this.bodyRef.invoice_lines.appendChild(row);
        this.bindLine(row);
        this.updateLinePositions();
        this.recalculate();
    }

    bindLine(row) {
        const discount = row.querySelector(".invoice-discount");
        const discountType = row.querySelector('[name="discount_type"]');
        const discountValue = row.querySelector('[name="discount_value"]');

        row.querySelector(".invoice-line-delete").addEventListener("click", () => {
            row.remove();
            this.updateLinePositions();
            this.recalculate();
        });

        row.querySelector(".invoice-discount-toggle").addEventListener("click", () => {
            discount.hidden = !discount.hidden;

            if (!discount.hidden && !discountType.value) {
                discountType.value = "percentage";
            }

            this.updateDiscountDisplay(row);
            this.recalculate();
        });

        row.querySelector(".invoice-discount-remove").addEventListener("click", () => {
            discount.hidden = true;
            discountType.value = "";
            discountValue.value = "0";
            row.querySelector('[name="discount_note"]').value = "";
            this.updateDiscountDisplay(row);
            this.recalculate();
        });

        row.querySelectorAll("input, select").forEach((field) => {
            field.addEventListener("input", () => this.recalculate());
            field.addEventListener("change", () => this.recalculate());
        });

        this.updateDiscountDisplay(row);
    }

    updateLinePositions() {
        this.bodyRef.invoice_lines
            .querySelectorAll(".invoice-line-row .line-position")
            .forEach((position, index) => {
                position.textContent = index + 1;
            });
    }

    recalculate() {
        let subtotalHt = 0;
        let totalDiscount = 0;
        let totalTax = 0;

        this.bodyRef.invoice_lines.querySelectorAll(".invoice-line-row").forEach((row) => {
            const quantity = Number(row.querySelector('[name="quantity"]').value) || 0;
            const unitPrice = Number(row.querySelector('[name="unit_price_excl_tax"]').value) || 0;
            const taxRate = Number(row.querySelector('[name="tax_rate"]').value) || 0;
            const discount = this.discountAmount(row, quantity * unitPrice);
            const lineTotal = Math.max(0, (quantity * unitPrice) - discount);

            subtotalHt += quantity * unitPrice;
            totalDiscount += discount;
            totalTax += lineTotal * taxRate / 100;
            row.querySelector(".line-total").textContent = this.formatAmount(lineTotal);
            row.querySelector(".line-discount-amount").textContent = this.formatAmount(discount);
            this.updateDiscountDisplay(row);
        });

        const totalHt = subtotalHt - totalDiscount;
        const hasDiscount = totalDiscount > 0;

        this.bodyRef.invoice_summary_subtotal.hidden = !hasDiscount;
        this.bodyRef.invoice_summary_discount.hidden = !hasDiscount;
        this.bodyRef.invoice_total_subtotal.textContent = this.formatAmount(subtotalHt);
        this.bodyRef.invoice_total_discount.textContent = `-${this.formatAmount(totalDiscount)}`;
        this.bodyRef.invoice_total_ht.textContent = this.formatAmount(totalHt);
        this.bodyRef.invoice_total_tax.textContent = this.formatAmount(totalTax);
        this.bodyRef.invoice_total_ttc.textContent = this.formatAmount(totalHt + totalTax);
    }

    discountAmount(row, grossAmount) {
        const discount = row.querySelector(".invoice-discount");

        if (discount.hidden) return 0;

        const type = row.querySelector('[name="discount_type"]').value;
        const value = Number(row.querySelector('[name="discount_value"]').value) || 0;

        if (type === "percentage") {
            return Math.max(0, Math.min(grossAmount, grossAmount * value / 100));
        }

        if (type === "fixed") {
            return Math.max(0, Math.min(grossAmount, value));
        }

        return 0;
    }

    updateDiscountDisplay(row) {
        const discount = row.querySelector(".invoice-discount");
        const type = row.querySelector('[name="discount_type"]').value;
        const toggle = row.querySelector(".invoice-discount-toggle");

        row.querySelector(".discount-suffix").textContent = type === "fixed" ? "€" : "%";
        toggle.textContent = discount.hidden ? "+ Remise" : "Remise active";
        toggle.classList.toggle("is-active", !discount.hidden);
    }

    bindClientDetails() {
        const form = this.bodyRef.invoice_form;
        const client = form.querySelector("#invoice-client");
        const hidden = client?.querySelector("input[name='client_uuid']");
        const fields = {
            address: form.querySelector("#invoice-client-address"),
            postalCode: form.querySelector("#invoice-client-postal-code"),
            city: form.querySelector("#invoice-client-city"),
            phone: form.querySelector("#invoice-client-phone"),
            email: form.querySelector("#invoice-client-email"),
        };

        if (!hidden || Object.values(fields).some((field) => !field)) return;

        const render = (data = {}) => {
            fields.address.textContent = [data.address_line1, data.address_line2]
                .filter(Boolean)
                .join(", ");
            fields.postalCode.textContent = data.postal_code || "";
            fields.city.textContent = data.city || "";
            fields.phone.textContent = data.phone || "";
            fields.email.textContent = data.email || "";
            fields.email.href = data.email ? `mailto:${data.email}` : "";
        };

        hidden.addEventListener("change", async () => {
            const uuid = hidden.value.trim();
            if (!uuid) {
                render();
                return;
            }

            try {
                const response = await fetch(`/Invoices/clientDetails?uuid=${encodeURIComponent(uuid)}`, {
                    credentials: "same-origin",
                });
                const payload = await response.json();
                render(payload.data?.[0] || {});
            } catch (error) {
                console.error("Client details load error", error);
            }
        });
    }

    bindPaymentTerms() {
        const form = this.bodyRef.invoice_form;
        const preset = form.querySelector("#invoice-payment-terms-preset");
        const value = form.querySelector("#invoice-payment-terms");
        const code = form.querySelector("#invoice-payment-terms-code");
        const customWrapper = form.querySelector(".invoice-payment-terms-custom");
        const customInput = form.querySelector("#invoice-payment-terms-custom-input");
        const issueDate = form.querySelector("#invoice-issue-date");
        const dueDate = form.querySelector("#invoice-due-date");

        if (!preset || !value || !code || !customWrapper || !customInput || !issueDate || !dueDate) return;

        const normalize = (text) => String(text || "")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .trim()
            .toLowerCase();
        const existingValue = value.value;
        const legacyLabels = {
            "30 jours puis fin de mois": "days_30_then_eom",
            "45 jours puis fin de mois": "days_45_then_eom",
        };
        const codeOption = [...preset.options].find((option) => option.value === code.value);
        const labelOption = [...preset.options].find((option) => (
            normalize(option.dataset.label) === normalize(existingValue)
            || legacyLabels[normalize(existingValue)] === option.value
            || (normalize(existingValue) === "sous 15 jours" && option.value === "days_15")
        ));
        const matchingOption = codeOption || labelOption;

        if (matchingOption) {
            preset.value = matchingOption.value;
            customInput.value = matchingOption.value === "custom"
                ? existingValue
                : matchingOption.dataset.label;
        } else {
            preset.value = "custom";
            customInput.value = existingValue;
        }

        const syncState = (recalculateDueDate = false) => {
            const option = preset.options[preset.selectedIndex];
            const isCustom = preset.value === "custom";

            customWrapper.hidden = !isCustom;
            customInput.required = isCustom;
            dueDate.readOnly = !isCustom;

            if (!isCustom) {
                value.value = option?.dataset.label || "";
                code.value = preset.value;
                if (recalculateDueDate) this.updateDueDate(preset.value, issueDate, dueDate);
            } else {
                code.value = "custom";
                value.value = customInput.value;
            }
        };

        preset.addEventListener("change", () => syncState(true));
        issueDate.addEventListener("change", () => {
            if (preset.value !== "custom") this.updateDueDate(preset.value, issueDate, dueDate);
        });
        customInput.addEventListener("input", () => {
            value.value = customInput.value;
        });

        syncState(false);
        if (form.dataset.existingInvoice !== "1" && !dueDate.value && preset.value !== "custom") {
            this.updateDueDate(preset.value, issueDate, dueDate);
        }
    }

    bindBusinessReference() {
        const form = this.bodyRef.invoice_form;
        const input = form.querySelector("#invoice-business-reference");
        const intent = form.querySelector('[name="business_reference_intent"]');
        const clear = form.querySelector('[name="business_reference_clear"]');
        if (!input || !intent) return;

        const update = () => {
            if (clear?.checked) {
                intent.value = "clear";
                input.disabled = true;
                input.setCustomValidity("");
                return;
            }

            input.disabled = false;
            if (form.dataset.existingInvoice === "1" && intent.value === "set" && input.value.trim() === "") {
                input.setCustomValidity("Pour supprimer la référence, cochez « Effacer la référence enregistrée ».");
            } else {
                input.setCustomValidity("");
            }
        };

        input.addEventListener("input", () => {
            if (clear) clear.checked = false;
            intent.value = "set";
            update();
        });
        clear?.addEventListener("change", () => {
            intent.value = clear.checked ? "clear" : (input.value.trim() === "" ? "preserve" : "set");
            update();
        });
        update();
    }

    updateDueDate(rule, issueDate, dueDate) {
        const calculated = this.calculateDueDate(issueDate.value, rule);
        if (calculated) dueDate.value = calculated;
    }

    calculateDueDate(issueDate, rule) {
        const parts = String(issueDate || "").split("-").map(Number);
        if (parts.length !== 3 || parts.some((part) => !Number.isInteger(part))) return "";

        const [year, month, day] = parts;
        const date = new Date(year, month - 1, day);
        if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) return "";

        const addDays = (days) => date.setDate(date.getDate() + days);
        const endOfMonth = () => date.setMonth(date.getMonth() + 1, 0);

        switch (rule) {
            case "cash":
            case "receipt":
                break;
            case "days_15":
                addDays(15);
                break;
            case "days_30":
                addDays(30);
                break;
            case "days_45":
                addDays(45);
                break;
            case "days_60":
                addDays(60);
                break;
            case "days_30_then_eom":
                addDays(30);
                endOfMonth();
                break;
            case "days_45_then_eom":
                addDays(45);
                endOfMonth();
                break;
            default:
                return "";
        }

        const pad = (number) => String(number).padStart(2, "0");
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    }

    save() {
        const form = this.bodyRef.invoice_form;

        if (this.invoiceSaving || form.inert) return;

        if (!form.reportValidity()) return;

        const data = this.collectFormData(form);
        data.id = data.id || null;
        data.lines = [...this.bodyRef.invoice_lines.querySelectorAll(".invoice-line-row")].map((row) => (
            Object.fromEntries(
                [...row.querySelectorAll("input, select")].map((field) => [field.name, field.value])
            )
        ));
        this.setInvoiceBusy(form, true);

        this.callAction("save", data, {
            callback: (json) => {
                this.setInvoiceBusy(form, false);
                if (json.success) {
                    UI.toast(json.toast, "ok");

                    const result = json.data || {};
                    if (result.api_mode) {
                        form.dataset.apiMode = "1";
                        form.dataset.apiWritable = "1";
                        if (result.api_totals) this.applyApiPersistedTotals(form, result.api_totals);
                        if (result.editor_context) {
                            form.querySelector('[name="api_editor_context"]').value = result.editor_context;
                        }
                        form.inert = false;
                    }

                    if (result.reload_required) {
                        UI.toast("Le brouillon est sauvegardé. L’éditeur recharge la version API actuelle.", "ok");
                        form.inert = true;
                        const staleRecord = this.resolveWindowRecord(form.closest(".window")?.id);
                        if (json.id) this.form(json.id, { refresh: true, windowRecord: staleRecord });
                        if (this.table) this.table.load(true);
                        return;
                    }

                    if (json.id) {
                        form.querySelector('[name="id"]').value = json.id;

                        const parentWindow = form.closest(".window");
                        const windowId = parentWindow ? parentWindow.id : null;
                        const record = this.resolveWindowRecord(windowId);

                        if (record) {
                            record.resourceId = json.id;
                            record.actions = this.formActions(json.id, {
                                apiMode: form.dataset.apiMode === "1",
                                apiWritable: form.dataset.apiWritable === "1",
                            });
                            this.renderWindowFooter(record);
                        }
                    }

                    if (this.table) {
                        this.table.load(true);
                    }
                    return;
                }

                UI.toast(json.error.message, "error");
            },
            onError: () => {
                this.setInvoiceBusy(form, false);
                UI.toast("Le réseau est indisponible. Vos valeurs restent dans le formulaire; réessayez sans les modifier pour reprendre la même tentative.", "error");
            },
        });
    }

    async issue(id, windowRecord = null, apiMode = false) {
        const form = this.bodyRef.invoice_form;

        if (this.invoiceSaving || form.inert) return;

        if (!apiMode && !form.reportValidity()) return;

        this.setInvoiceBusy(form, true);
        const confirmed = await UI.confirm({
            type: "warning",
            message: apiMode
                ? "Émettre la dernière version enregistrée de cette facture ?<br><br>L’API attribuera un numéro légal définitif. Les modifications non enregistrées ne seront pas incluses. Après émission, la facture sera consultable en lecture seule."
                : "Émettre cette facture ?<br><br>Un numéro définitif va lui être attribué. Après émission, elle ne pourra plus être modifiée ni supprimée comme un brouillon.",
            yesText: "Émettre",
            noText: "Annuler",
        });

        if (!confirmed) {
            this.setInvoiceBusy(form, false);
            return;
        }

        const data = apiMode
            ? { id, api_issue_context: form.querySelector('[name="api_issue_context"]')?.value || "" }
            : this.collectFormData(form);
        data.id = id;
        if (!apiMode) {
            data.lines = [...this.bodyRef.invoice_lines.querySelectorAll(".invoice-line-row")].map((row) => (
                Object.fromEntries(
                    [...row.querySelectorAll("input, select")].map((field) => [field.name, field.value])
                )
            ));
        }

        this.callAction("issue", data, {
            callback: (json) => {
                this.setInvoiceBusy(form, false);
                if (!json.success) {
                    UI.toast(json.error.message, "error");
                    return;
                }

                UI.toast(json.toast, "ok");
                if (this.table) this.table.load(true);

                const record = windowRecord || this.resolveWindowRecord(form.closest(".window")?.id);
                if (record) this.closeWindow(record.id);
                this.view(id);
            },
            onError: () => {
                this.setInvoiceBusy(form, false);
                UI.toast("Le réseau est indisponible. Vérifiez l’état de la facture avant de réessayer.", "error");
            },
        });
    }

    view(id, { refresh = false, windowId = null, onRefreshFailure = null } = {}) {
        this.actions = [];
        const invoiceId = Number(id);
        const targetWindowId = windowId || this.buildWindowId("Invoices", null, "view", invoiceId);
        this.callAction("view", { id: invoiceId }, {
            refresh,
            windowId: refresh ? targetWindowId : null,
            callback: (json) => {
                if (!json.success) {
                    if (refresh) onRefreshFailure?.();
                    return;
                }

                const windowRecord = this.resolveWindowRecord(targetWindowId);
                if (!windowRecord) return;
                const facturxButton = windowRecord.body.querySelector(`[data-facturx-generate="${invoiceId}"]`);
                if (facturxButton) this.bindDocumentGenerateButton(facturxButton, {
                    id: invoiceId,
                    action: "facturxGenerate",
                    windowId: targetWindowId,
                    confirmation: "Générer et archiver le Factur-X de cette facture émise ? Le document sera ensuite conservé à l’identique.",
                    failure: "Le service Factur-X est temporairement indisponible.",
                });

                const pdfButton = windowRecord.body.querySelector(`[data-invoice-pdf-generate="${invoiceId}"]`);
                if (pdfButton) this.bindDocumentGenerateButton(pdfButton, {
                    id: invoiceId,
                    action: "pdfGenerate",
                    windowId: targetWindowId,
                    confirmation: "Générer et archiver le PDF de cette facture émise ? Le document sera conservé à l’identique.",
                    failure: "Le PDF n’a pas pu être généré. La facture reste inchangée.",
                });

                const paymentForm = windowRecord.body.querySelector(`[data-invoice-payment-form="${invoiceId}"]`);
                if (paymentForm) paymentForm.addEventListener("submit", (event) => {
                    event.preventDefault();
                    const submit = paymentForm.querySelector('button[type="submit"]');
                    if (!submit || submit.disabled) return;
                    submit.disabled = true;
                    const data = Object.fromEntries(new FormData(paymentForm).entries());
                    this.callAction("recordPayment", data, {
                        callback: (result) => {
                            if (result.success) {
                                UI.toast(result.toast || "Le règlement a été enregistré.", "ok");
                                this.view(invoiceId, { refresh: true, windowId: targetWindowId });
                                return;
                            }
                            submit.disabled = false;
                            if (result.error?.code === 409) {
                                this.view(invoiceId, { refresh: true, windowId: targetWindowId });
                            }
                            UI.toast(result.error?.message || "Le règlement n’a pas été enregistré.", "error");
                        },
                        onError: () => {
                            submit.disabled = false;
                            UI.toast("Réponse réseau incertaine. Réessayez sans modifier le formulaire pour conserver la même clé de tentative.", "error");
                        },
                    });
                });
            },
            onError: () => {
                if (refresh) onRefreshFailure?.();
            },
        });
    }

    bindDocumentGenerateButton(button, { id, action, windowId, confirmation, failure }) {
        if (button.__invoiceDocumentClick) {
            button.removeEventListener("click", button.__invoiceDocumentClick);
        }
        const originalLabel = button.textContent;
        const originalWidth = button.style.width;
        let pending = false;
        let generated = false;

        const setBusy = (label) => {
            if (!button.style.width) button.style.width = `${button.getBoundingClientRect().width}px`;
            button.disabled = true;
            button.setAttribute("aria-busy", "true");
            const spinner = document.createElementNS("http://www.w3.org/2000/svg", "svg");
            spinner.setAttribute("viewBox", "0 0 16 16");
            spinner.setAttribute("width", "14");
            spinner.setAttribute("height", "14");
            spinner.setAttribute("aria-hidden", "true");
            spinner.style.flex = "0 0 14px";
            spinner.style.marginRight = "6px";
            const circle = document.createElementNS("http://www.w3.org/2000/svg", "circle");
            circle.setAttribute("cx", "8");
            circle.setAttribute("cy", "8");
            circle.setAttribute("r", "6");
            circle.setAttribute("fill", "none");
            circle.setAttribute("stroke", "currentColor");
            circle.setAttribute("stroke-width", "2");
            circle.setAttribute("stroke-dasharray", "26 12");
            const rotate = document.createElementNS("http://www.w3.org/2000/svg", "animateTransform");
            rotate.setAttribute("attributeName", "transform");
            rotate.setAttribute("type", "rotate");
            rotate.setAttribute("from", "0 8 8");
            rotate.setAttribute("to", "360 8 8");
            rotate.setAttribute("dur", "0.8s");
            rotate.setAttribute("repeatCount", "indefinite");
            circle.appendChild(rotate);
            spinner.appendChild(circle);
            const text = document.createElement("span");
            text.textContent = label;
            button.replaceChildren(spinner, text);
        };
        const setReady = (label) => {
            pending = false;
            button.disabled = false;
            button.removeAttribute("aria-busy");
            button.style.width = originalWidth;
            button.textContent = label;
        };
        const refreshAfterGeneration = () => {
            setBusy("Actualisation…");
            this.view(id, {
                refresh: true,
                windowId,
                onRefreshFailure: () => {
                    generated = true;
                    setReady("Actualiser la fiche");
                    UI.toast("Le document a bien été généré, mais la fiche n’a pas pu être actualisée. Cliquez sur « Actualiser la fiche » pour relire son statut, sans relancer la génération.", "warning");
                },
            });
        };
        const onClick = async () => {
            if (pending) return;
            pending = true;
            button.disabled = true;

            if (generated) {
                setBusy("Actualisation…");
                this.view(id, {
                    refresh: true,
                    windowId,
                    onRefreshFailure: () => {
                        setReady("Actualiser la fiche");
                        UI.toast("La fiche n’a pas pu être actualisée. Réessayez « Actualiser la fiche ».", "warning");
                    },
                });
                return;
            }

            let confirmed = false;
            try {
                confirmed = await UI.confirm({ type: "info", message: confirmation, yesText: "Générer", noText: "Annuler" });
            } catch (_) {
                setReady(originalLabel);
                return;
            }
            if (!confirmed) {
                setReady(originalLabel);
                return;
            }

            setBusy("Génération…");
            this.callAction(action, { id }, {
                callback: (result) => {
                    if (result.success) {
                        generated = true;
                        refreshAfterGeneration();
                        return;
                    }
                    setReady(originalLabel);
                    UI.toast(result.error?.message || failure, "error");
                },
                onError: () => {
                    setReady(originalLabel);
                    UI.toast(failure, "error");
                },
            });
        };
        button.__invoiceDocumentClick = onClick;
        button.addEventListener("click", onClick);
    }

    async confirmDelete(id, windowRecord = null) {
        if (this.invoiceSaving) return;
        const form = this.bodyRef.invoice_form;
        this.setInvoiceBusy(form, true);
        this.callAction("actionAvailability", { id }, {
            callback: async (availability) => {
                if (!availability.success) {
                    this.setInvoiceBusy(form, false);
                    UI.toast(availability.error.message, "error");
                    return;
                }
                if (availability.data?.can_delete !== true) {
                    this.setInvoiceBusy(form, false);
                    UI.toast(availability.data?.api_mode
                        ? "La suppression des brouillons API est désactivée."
                        : "Cette facture ne peut plus être supprimée.", "error");
                    return;
                }

                const confirmed = await UI.confirm({
                    type: "warning",
                    message: "Voulez-vous supprimer définitivement ce brouillon et ses lignes ?",
                    yesText: "Supprimer",
                    noText: "Annuler",
                });
                if (!confirmed) {
                    this.setInvoiceBusy(form, false);
                    return;
                }

                this.callAction("delete", { id }, {
                    callback: (json) => {
                        this.setInvoiceBusy(form, false);
                        if (!json.success) {
                            UI.toast(json.error.message, "error");
                            return;
                        }

                        UI.toast(json.toast, "ok");
                        if (this.table) this.table.load(true);
                        if (windowRecord) this.closeWindow(windowRecord.id);
                    },
                    onError: () => {
                        this.setInvoiceBusy(form, false);
                        UI.toast("Le réseau est indisponible. Vérifiez l’état du brouillon avant de réessayer.", "error");
                    },
                });
            },
            onError: () => {
                this.setInvoiceBusy(form, false);
                UI.toast("Impossible de vérifier la provenance. Aucune suppression n’a été tentée.", "error");
            },
        });
    }

    formatAmount(value) {
        return `${value.toFixed(2).replace(".", ",")} €`;
    }

    setInvoiceBusy(form, busy) {
        this.invoiceSaving = busy;
        if (form) form.inert = busy;
        const record = form ? this.resolveWindowRecord(form.closest(".window")?.id) : this.getActiveWindowRecord();
        record?.footerActions?.querySelectorAll("button").forEach((button) => { button.disabled = busy; });
    }

    applyApiPersistedTotals(form, totals = null) {
        const values = totals || {
            subtotal_excl_tax: form.dataset.apiSubtotal,
            discount_total_excl_tax: form.dataset.apiDiscount,
            tax_total: form.dataset.apiTax,
            total_incl_tax: form.dataset.apiTotal,
        };
        if (!values.total_incl_tax) return;
        const cents = (value) => {
            const [whole, fraction = ""] = String(value).split(".");
            const sign = whole.startsWith("-") ? -1n : 1n;
            const integer = whole.replace(/^-/, "");
            return sign * (BigInt(integer) * 100n + BigInt((fraction + "00").slice(0, 2)));
        };
        const format = (amount) => {
            const absolute = amount < 0n ? -amount : amount;
            const whole = (absolute / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, " ");
            const fraction = (absolute % 100n).toString().padStart(2, "0");
            return `${amount < 0n ? "-" : ""}${whole},${fraction} €`;
        };
        const subtotal = cents(values.subtotal_excl_tax || "0");
        const discount = cents(values.discount_total_excl_tax || "0");
        this.bodyRef.invoice_summary_subtotal.hidden = discount === 0n;
        this.bodyRef.invoice_summary_discount.hidden = discount === 0n;
        this.bodyRef.invoice_total_subtotal.textContent = format(subtotal);
        this.bodyRef.invoice_total_discount.textContent = `-${format(discount)}`;
        this.bodyRef.invoice_total_ht.textContent = format(subtotal - discount);
        this.bodyRef.invoice_total_tax.textContent = format(cents(values.tax_total || "0"));
        this.bodyRef.invoice_total_ttc.textContent = format(cents(values.total_incl_tax));
    }
}
