<script setup>
import { computed, ref, watch } from 'vue';
const props = defineProps({ variants: { type: Array, default: () => [] }, modelValue: [String, Number], id: { type: String, default: 'product-variant' }, disabled: Boolean });
const emit = defineEmits(['update:modelValue', 'change']);
const money = value => new Intl.NumberFormat('ja-JP', { maximumFractionDigits: 4 }).format(Number(value) || 0);
const names = computed(() => props.variants[0]?.selector_names ?? []);
const choices = ref([]);
const values = variant => variant.attribute_values?.map(a => a.value) ?? [];
watch([() => props.variants, () => props.modelValue], () => {
  const selected = props.variants.find(v => String(v.id) === String(props.modelValue));
  choices.value = selected ? values(selected) : [];
}, { immediate: true });
function options(index) {
  const matches = props.variants.filter(v => choices.value.slice(0, index).every((choice,i) => values(v)[i] === choice));
  return [...new Set(matches.map(v => values(v)[index]))];
}
function choose(index, value) {
  const prefix = [...choices.value.slice(0, index), value];
  const matches = props.variants.filter(v => prefix.every((choice,i) => values(v)[i] === choice));
  const previous = matches.find(v => choices.value.slice(index+1).every((choice,i) => values(v)[index+1+i] === choice));
  const selected = previous ?? matches[0];
  if (selected) select(String(selected.id));
}
function label(variant) {
  const attributes = values(variant).filter(Boolean).join(' / ');
  const availability = Number(variant.available_quantity) > 0 ? '在庫あり' : (variant.shortage_policy === 'backorder' ? '取り寄せ' : '在庫なし');
  return (attributes || variant.name) + ' — ' + money(variant.price_including_tax) + '円（税込）— ' + (variant.purchase_unavailable_reason ? variant.sale_status : availability);
}
function select(value) {
  emit('update:modelValue', value);
  emit('change', value);
}
</script>
<template>
  <div v-if="names.length" class="grid gap-3 sm:grid-cols-2">
    <label v-for="(name,j) in names" :key="name" class="text-sm">{{ name }}
      <select :id="j ? id + '-' + j : id" class="field" :value="choices[j] ?? ''" :disabled="disabled || j > choices.length" @change="choose(j,$event.target.value)">
        <option disabled value="">選択してください</option>
        <option v-for="v in options(j)" :key="v" :value="v">{{ v }}</option>
      </select>
    </label>
  </div>
  <select v-else :id="id" :value="modelValue" :disabled="disabled" class="field" @change="select($event.target.value)">
    <option value="" disabled>バリエーションを選択してください</option>
    <option v-for="variant in variants" :key="variant.id" :value="String(variant.id)">{{ label(variant) }}</option>
  </select>
</template>
