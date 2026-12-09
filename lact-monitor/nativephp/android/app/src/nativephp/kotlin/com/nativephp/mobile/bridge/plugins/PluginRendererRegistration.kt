package com.nativephp.mobile.bridge.plugins

import com.nativephp.mobile.ui.nativerender.NativeRendererRegistry
import com.nativephp.mobile.ui.nativerender.NodeRenderer
import com.nativephp.plugins.native_ui.ui.AccordionRenderer
import com.nativephp.plugins.native_ui.ui.ActivityIndicatorRenderer
import com.nativephp.plugins.native_ui.ui.BadgeRenderer
import com.nativephp.plugins.native_ui.ui.BareTextInputRenderer
import com.nativephp.plugins.native_ui.ui.BottomNavRenderer
import com.nativephp.plugins.native_ui.ui.BottomSheetRenderer
import com.nativephp.plugins.native_ui.ui.ButtonGroupRenderer
import com.nativephp.plugins.native_ui.ui.ButtonRenderer
import com.nativephp.plugins.native_ui.ui.CanvasRenderer
import com.nativephp.plugins.native_ui.ui.CarouselRenderer
import com.nativephp.plugins.native_ui.ui.CheckboxRenderer
import com.nativephp.plugins.native_ui.ui.ChipRenderer
import com.nativephp.plugins.native_ui.ui.CircleRenderer
import com.nativephp.plugins.native_ui.ui.ColumnRenderer
import com.nativephp.plugins.native_ui.ui.DatePickerRenderer
import com.nativephp.plugins.native_ui.ui.DividerRenderer
import com.nativephp.plugins.native_ui.ui.EmojiPickerRenderer
import com.nativephp.plugins.native_ui.ui.EmptyRenderer
import com.nativephp.plugins.native_ui.ui.FilledTextInputRenderer
import com.nativephp.plugins.native_ui.ui.GestureAreaRenderer
import com.nativephp.plugins.native_ui.ui.IconRenderer
import com.nativephp.plugins.native_ui.ui.ImageRenderer
import com.nativephp.plugins.native_ui.ui.LazyGridRenderer
import com.nativephp.plugins.native_ui.ui.LazyStackRenderer
import com.nativephp.plugins.native_ui.ui.LineRenderer
import com.nativephp.plugins.native_ui.ui.ListItemRenderer
import com.nativephp.plugins.native_ui.ui.ListRenderer
import com.nativephp.plugins.native_ui.ui.ModalRenderer
import com.nativephp.plugins.native_ui.ui.OutlinedTextInputRenderer
import com.nativephp.plugins.native_ui.ui.PagerRenderer
import com.nativephp.plugins.native_ui.ui.PopoverRenderer
import com.nativephp.plugins.native_ui.ui.PressableRenderer
import com.nativephp.plugins.native_ui.ui.ProgressBarRenderer
import com.nativephp.plugins.native_ui.ui.RadioGroupRenderer
import com.nativephp.plugins.native_ui.ui.RadioRenderer
import com.nativephp.plugins.native_ui.ui.RectRenderer
import com.nativephp.plugins.native_ui.ui.RefreshableRenderer
import com.nativephp.plugins.native_ui.ui.RowRenderer
import com.nativephp.plugins.native_ui.ui.ScrollViewRenderer
import com.nativephp.plugins.native_ui.ui.SelectRenderer
import com.nativephp.plugins.native_ui.ui.SheetPaneRenderer
import com.nativephp.plugins.native_ui.ui.SideNavRenderer
import com.nativephp.plugins.native_ui.ui.SliderRenderer
import com.nativephp.plugins.native_ui.ui.SpacerRenderer
import com.nativephp.plugins.native_ui.ui.StackRenderer
import com.nativephp.plugins.native_ui.ui.TabRenderer
import com.nativephp.plugins.native_ui.ui.TabRowRenderer
import com.nativephp.plugins.native_ui.ui.TextRenderer
import com.nativephp.plugins.native_ui.ui.ToggleRenderer
import com.nativephp.plugins.native_ui.ui.TopBarRenderer
import com.nativephp.plugins.native_ui.ui.VirtualListRenderer
import com.nativephp.plugins.native_ui.ui.WebviewRenderer

// AUTO-GENERATED FILE - DO NOT EDIT
// Generated from installed NativePHP UI plugins

fun registerPluginRenderers() {
    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("text", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        TextRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("image", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ImageRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("column", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ColumnRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("row", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        RowRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("stack", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        StackRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("scroll_view", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ScrollViewRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("lazy_grid", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        LazyGridRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("gesture_area", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        GestureAreaRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("refreshable", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        RefreshableRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("pressable", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        PressableRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("canvas", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        CanvasRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("spacer", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        SpacerRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("divider", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        DividerRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("rect", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        RectRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("circle", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        CircleRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("line", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        LineRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("top_bar", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        TopBarRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("top_bar_action", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("bottom_nav", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        BottomNavRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("bottom_nav_item", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("side_nav", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        SideNavRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("side_nav_item", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("side_nav_group", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("side_nav_header", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("horizontal_divider", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        DividerRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("list", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ListRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("virtual_list", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        VirtualListRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("lazy_stack", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        LazyStackRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("modal", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ModalRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("popover", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        PopoverRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("button", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ButtonRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("progress_bar", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ProgressBarRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("activity_indicator", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ActivityIndicatorRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("icon", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        IconRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("outlined_text_input", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        OutlinedTextInputRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("bare_text_input", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        BareTextInputRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("filled_text_input", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        FilledTextInputRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("toggle", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ToggleRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("checkbox", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        CheckboxRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("slider", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        SliderRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("select", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        SelectRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("date_picker", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        DatePickerRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("emoji_picker", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmojiPickerRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("radio_group", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        RadioGroupRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("radio", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        RadioRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("badge", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        BadgeRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("chip", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ChipRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("list_item", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ListItemRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("list_section", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("list_placeholder", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("sticky_header", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ColumnRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("tab_row", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        TabRowRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("tab", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        TabRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("bottom_sheet", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        BottomSheetRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("button_group", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        ButtonGroupRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("pager", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        PagerRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("pager_header", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("pager_overlay", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("carousel", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        CarouselRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("native_drawer", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("floating_overlay", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("webview", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        WebviewRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("accordion", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        AccordionRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("accordion_content", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("accordion_header", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("background_layer", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        EmptyRenderer.Render(node, modifier)
    })

    // Plugin: nativephp/mobile-ui
    NativeRendererRegistry.register("sheet_pane", "nativephp/mobile-ui", NodeRenderer { node, modifier ->
        SheetPaneRenderer.Render(node, modifier)
    })
}