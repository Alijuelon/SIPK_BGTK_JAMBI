import { ref } from 'vue';

export const pageTitle = ref('');

export function setPageTitle(title: string): void {
    pageTitle.value = title.trim();
}
