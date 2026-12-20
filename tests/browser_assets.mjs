// Both placeholders in the module templates expect complete script elements.
// Inline the pinned local assets even in synthetic IPSView pages without a gateway.
export function browserScripts(read, renderer) {
    return {
        INTERACTION_SCRIPT: '<script>' + read('libs/helper/visualization/interaction.min.js') + '</script>',
        ECHARTS_SCRIPT: '<script>' + read('libs/echarts/6.1.0/echarts.' + renderer + '.min.js') + '</script>'
    };
}
